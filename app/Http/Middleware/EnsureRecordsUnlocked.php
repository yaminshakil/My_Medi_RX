<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Symfony\Component\HttpFoundation\Response;

/**
 * Asks for a fingerprint, face or password before health records are shown,
 * for people who switched the records lock on.
 */
class EnsureRecordsUnlocked
{
    public const MINUTES = 15;

    private const SESSION_KEY = 'records_unlocked_until';

    private const PROTECTED_ROUTES = [
        'patient.care.*',
        'admin.vaccinations.*',
        'prescriptions.index',
        'prescriptions.show',
        'eprescription.pdf',
        'patients.profile.*',
    ];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->records_lock || ! $request->routeIs(...self::PROTECTED_ROUTES)) {
            return $next($request);
        }

        if (self::isUnlocked($request)) {
            self::unlock($request);

            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => 'Unlock your health records first.', 'locked' => true], 423);
        }

        return Redirect::guest(route('patient.security.unlock'));
    }

    public static function isUnlocked(Request $request): bool
    {
        return $request->session()->get(self::SESSION_KEY, 0) >= now()->timestamp;
    }

    public static function unlock(Request $request): void
    {
        $request->session()->put(self::SESSION_KEY, now()->addMinutes(self::MINUTES)->timestamp);
    }

    public static function lock(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }
}
