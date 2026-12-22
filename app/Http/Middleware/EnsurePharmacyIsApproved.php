<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps patients' prescriptions away from a pharmacy until an administrator has
 * checked its licence and pharmacist.
 */
class EnsurePharmacyIsApproved
{
    public function handle(Request $request, Closure $next): Response
    {
        $pharmacy = $request->user()->pharmacy;

        if ($pharmacy?->isApproved()) {
            return $next($request);
        }

        $message = $pharmacy === null
            ? 'Register your pharmacy first.'
            : 'This page opens after an administrator has approved your pharmacy.';

        abort_if($request->expectsJson() && ! $request->inertia(), 403, $message);

        return to_route('pharmacy.profile')->with('error', $message);
    }
}
