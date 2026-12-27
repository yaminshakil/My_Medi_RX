<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps hospital accounts out of patient, doctor and booking pages until an
 * administrator has checked their licences and approved the hospital.
 */
class EnsureHospitalIsApproved
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->hasRole('Admin') || ! $user->hasRole('Hospital')) {
            return $next($request);
        }

        $hospital = $user->workplace();

        if ($hospital?->isApproved()) {
            return $next($request);
        }

        $message = $hospital === null
            ? 'Register your hospital first.'
            : 'This page opens after an administrator has approved your hospital.';

        abort_if($request->expectsJson(), 403, $message);

        return ($hospital === null ? to_route('hospital.create') : to_route('hospital.verification', $hospital->uuid))
            ->with('error', $message);
    }
}
