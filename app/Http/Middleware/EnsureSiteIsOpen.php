<?php

namespace App\Http\Middleware;

use App\Services\Admin\SiteMaintenance;
use App\Services\Admin\Staff;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows the maintenance notice to everyone but staff while the site is closed.
 */
class EnsureSiteIsOpen
{
    /** Staff must be able to sign in, and a payment already made must still be recorded. */
    private const ALWAYS_OPEN = [
        'login', 'login.*', 'logout', 'password.*', 'language.switch', 'sslcommerz.*', 'medication-doses.respond',
        'api.v1.settings.index', 'api.v1.api.sslcommerz.*',
    ];

    public function __construct(private readonly SiteMaintenance $maintenance) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $guard = 'web'): Response
    {
        $status = $this->maintenance->status();

        if (! $status['on'] || $request->routeIs(...self::ALWAYS_OPEN) || $request->is('login', 'up')) {
            return $next($request);
        }

        $user = Auth::guard($guard)->user();

        if ($user !== null && Staff::isStaff($user)) {
            return $next($request);
        }

        $message = $status['message'] ?? 'MediRx is closed for a short time for maintenance. Please try again later.';

        $response = $guard === 'api' || ($request->expectsJson() && ! $request->header('X-Inertia'))
            ? response()->json(['success' => false, 'statusCode' => 503, 'message' => $message, 'code' => 'MAINTENANCE', 'until' => $status['until']])
            : Inertia::render('Maintenance', ['notice' => $status, 'signedIn' => $user !== null])->toResponse($request);

        return $response->setStatusCode(503);
    }
}
