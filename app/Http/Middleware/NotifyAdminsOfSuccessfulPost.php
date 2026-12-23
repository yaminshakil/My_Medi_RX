<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Notifications\ApiPostActionNotification;
use App\Notifications\PostActionNotification;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class NotifyAdminsOfSuccessfulPost
{
    /** Includes a patient's own health actions: they are private, and several happen every day. */
    private const SILENT_ROUTES = [
        'notifications.read',
        'api.v1.register',
        'api.v1.device-token.store',
        'api.v1.auth.*',
        'api.v1.doctor.*',
        'api.v1.patient.family.*',
        'boost.*',
        'patient.care.*',
        'patient.security.*',
        'push-subscriptions.*',
        'medication-doses.respond',
        // Staff work is in the central log.
        'admin.doctor-verifications.*',
        'admin.prescription-monitor.*',
        'admin.announcements.*',
        'admin.chatbot-knowledge.*',
        // This one tells the administrators itself.
        'doctor.verification.*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($this->shouldNotifyActor($request, $response)) {
            $actor = $request->user();
            $routeAction = $request->route()?->getName() ?? $request->route()?->uri() ?? $request->path();
            $action = Str::headline(str_replace(['api.v1.', 'api/v1/', '.', '/', '{', '}'], ' ', $routeAction));

            if ($actor instanceof User) {
                Notification::send($actor, new ApiPostActionNotification($action));
            }
        }

        if (! $this->shouldNotifyAdmins($request, $response)) {
            return $response;
        }

        $route = $request->route();
        $routeAction = $route?->getName() ?? $route?->uri() ?? $request->path();
        $action = Str::headline(str_replace(['.', '/', '{', '}'], ' ', $routeAction));
        // By role name, whatever the guard: User::role() throws when the role is missing.
        $admins = User::query()->whereHas('roles', fn ($query) => $query->where('name', 'Admin'))->get();

        Notification::send(
            $admins,
            new PostActionNotification(
                action: $action,
                url: route('dashboard', absolute: false),
            )
        );

        return $response;
    }

    private function shouldNotifyActor(Request $request, Response $response): bool
    {
        return $request->isMethod('post')
            && $response->isSuccessful()
            && ! $request->routeIs(...self::SILENT_ROUTES)
            && ! $request->is('_boost', '_boost/*', 'broadcasting/auth');
    }

    private function shouldNotifyAdmins(Request $request, Response $response): bool
    {
        if (! $request->isMethod('post') || (! $response->isSuccessful() && ! $response->isRedirection())) {
            return false;
        }

        if (
            $request->routeIs(...self::SILENT_ROUTES)
            || $request->is('_boost', '_boost/*', 'broadcasting/auth')
        ) {
            return false;
        }

        // This middleware runs after the session is saved, and saving moves this
        // request's flash keys out of "_flash.new", so check the keys themselves.
        if ($request->hasSession() && ($request->session()->has('errors') || $request->session()->has('error'))) {
            return false;
        }

        return true;
    }
}
