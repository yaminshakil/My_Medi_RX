<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Notifications\ApiPostActionNotification;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Leaves a receipt in the app's notification list for the person who did something. */
class NotifyActorOfSuccessfulPost
{
    /** Includes a patient's own health actions: they are private, and several happen every day. */
    private const SILENT_ROUTES = [
        'notifications.*',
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

        return $response;
    }

    private function shouldNotifyActor(Request $request, Response $response): bool
    {
        return $request->isMethod('post')
            && $response->isSuccessful()
            && ! $request->routeIs(...self::SILENT_ROUTES)
            && ! $request->is('_boost', '_boost/*', 'broadcasting/auth');
    }
}
