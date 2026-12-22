<?php

namespace App\Http\Controllers\Pharmacy;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pharmacy\SaveOwnPharmacyRequest;
use App\Models\Pharmacist;
use App\Models\PharmacyLicense;
use App\Services\Pharmacy\PharmacyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class PharmacyProfileController extends Controller
{
    public function show(Request $request): Response
    {
        $pharmacy = $request->user()->pharmacy()->with(['address', 'licenses', 'pharmacists'])->first();

        return Inertia::render('Pharmacy/Profile', [
            'pharmacy' => $pharmacy === null ? null : [
                ...$pharmacy->only(['name', 'phone', 'email', 'description', 'status', 'rejection_reason', 'expiry_alert_days']),
                'logo'    => $pharmacy->logo ? Storage::disk('public')->url($pharmacy->logo) : null,
                'address' => $pharmacy->address?->only([
                    'address_line_1', 'address_line_2', 'division', 'district', 'upazila', 'union', 'postal_code', 'latitude', 'longitude',
                ]),
            ],
            'licenses' => $pharmacy?->licenses->map(fn (PharmacyLicense $license): array => [
                ...$license->only(['id', 'license_number', 'license_type', 'status', 'rejection_reason']),
                'issued_date' => $license->issued_date?->toDateString(),
                'expiry_date' => $license->expiry_date?->toDateString(),
                'expired'     => $license->expiry_date !== null && $license->expiry_date->isBefore(today()),
            ]) ?? [],
            'pharmacists' => $pharmacy?->pharmacists->map(fn (Pharmacist $pharmacist): array => $pharmacist->only([
                'id', 'name', 'registration_number', 'phone', 'email', 'qualification', 'is_primary', 'status', 'rejection_reason',
            ])) ?? [],
        ]);
    }

    public function save(SaveOwnPharmacyRequest $request, PharmacyService $pharmacies): RedirectResponse
    {
        $isNew = $request->user()->pharmacy === null;
        $pharmacies->saveProfile($request->user(), $request->safe()->except('logo'), $request->file('logo'));

        return to_route('pharmacy.profile')->with('success', $isNew
            ? 'Pharmacy registered. Now add your drug licence and pharmacist below.'
            : 'Pharmacy details saved.');
    }
}
