<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Admin\AuditTrail;
use App\Services\Admin\Staff;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a record of everything administrators and staff change. Field names are
 * kept, never the values.
 */
class RecordStaffActivity
{
    /** Signing in and out is recorded as a security event instead. */
    private const SKIPPED = ['notifications.read', 'logout', 'login', 'login.*', 'push-subscriptions.*', 'boost.*'];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $description = AuditTrail::description($request);

        if (($request->isMethodSafe() && $description === null) || $request->routeIs(...self::SKIPPED) || $request->is('login', 'logout')) {
            return $response;
        }

        $user = rescue(fn () => $request->user(), null, false);

        if (! $user instanceof User || ! rescue(fn () => Staff::isStaff($user), false, false)) {
            return $response;
        }

        $failed = $response->getStatusCode() >= 400
            || ($request->hasSession() && ($request->session()->has('errors') || $request->session()->has('error')));

        // A form sent back for correction changed nothing.
        if ($failed && $response->getStatusCode() !== 403) {
            return $response;
        }

        $name = $request->route()?->getName() ?: $request->route()?->uri() ?: $request->path();
        $subject = $description[1] ?? collect($request->route()?->parameters() ?? [])->first(fn (mixed $value): bool => $value instanceof Model);

        AuditTrail::record(
            $failed ? 'security' : 'admin',
            $failed ? 'Access refused' : Str::headline(str_replace('.', ' ', $name)),
            $description[0] ?? Str::headline(str_replace(['.', '/', '{', '}'], ' ', $name)),
            $user,
            $subject,
            array_filter([
                'page'   => $request->method().' '.Str::limit($request->path(), 150),
                'fields' => array_values(array_diff(array_keys($request->post()), ['_token', '_method'])),
            ]),
            $failed ? 'warning' : 'info',
        );

        return $response;
    }
}
