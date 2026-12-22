<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps patients' records and prescriptions closed to a doctor until an
 * administrator has checked the BMDC number and certificates. Everything is
 * closed unless it is listed here.
 */
class EnsureDoctorIsApproved
{
    private const OPEN_PAGES = [
        'doctor.verification.*',
        'doctor.profile',
        'doctor.profile.*',
        'doctor.educations.*',
        'doctor.experiences.*',
        'doctor.signature.*',
        'user.profile',
        'profile.*',
        'password.*',
        'devices.*',
        'appearance',
        'notifications.read',
        'push-subscriptions.*',
        'language.switch',
        'verification.*',
        'login',
        'logout',
        'subscriptions.*',
        'sslcommerz.*',
        'prescriptions.verify',
        'prescriptions.qr.pdf',
    ];

    private const OPEN_ADDRESSES = ['/', 'up', 'confirm-password', 'divisions', 'districts/*', 'thanas/*', 'email/*', 'storage/*'];

    private const OPEN_APP_ADDRESSES = [
        'api/v1/auth/*',
        'api/v1/refresh-token',
        'api/v1/user',
        'api/v1/settings',
        'api/v1/notifications',
        'api/v1/notifications/*',
        'api/v1/announcements',
        'api/v1/medical-specialties',
        'api/v1/doctors',
        'api/v1/doctors/*',
        'api/v1/locations/*',
        'api/v1/subscriptions/*',
        'api/v1/subscription-plans*',
        'api/v1/subscription-payments*',
        'api/v1/payments/*',
    ];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $guard = 'web'): Response
    {
        $user = Auth::guard($guard)->user();

        // By role name, whatever the guard.
        if ($user === null || ! $user->roles->contains('name', 'Doctor') || $user->roles->contains('name', 'Admin')) {
            return $next($request);
        }

        $isOpen = $guard === 'api'
            ? $request->is(...self::OPEN_APP_ADDRESSES)
            : $request->routeIs(...self::OPEN_PAGES) || $request->is(...self::OPEN_ADDRESSES);

        if ($isOpen || $user->doctor?->isApproved()) {
            return $next($request);
        }

        $message = 'This opens after an administrator has checked your BMDC number and approved your account.';

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['success' => false, 'statusCode' => 403, 'message' => $message, 'code' => 'DOCTOR_NOT_APPROVED'], 403);
        }

        return to_route('doctor.verification.show');
    }
}
