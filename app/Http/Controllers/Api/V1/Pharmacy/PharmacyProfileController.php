<?php

namespace App\Http\Controllers\Api\V1\Pharmacy;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pharmacy\SaveOwnPharmacyRequest;
use App\Http\Requests\Pharmacy\SavePharmacistRequest;
use App\Models\Pharmacist;
use App\Models\PharmacyLicense;
use App\Models\User;
use App\Services\ApiResponseService;
use App\Services\Pharmacy\PharmacyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PharmacyProfileController extends Controller
{
    public function __construct(private PharmacyService $pharmacies) {}

    public function show(Request $request): JsonResponse
    {
        abort_if($request->user()->pharmacy === null, 404, 'Register your pharmacy first.');

        return ApiResponseService::success($this->present($request->user()));
    }

    public function update(SaveOwnPharmacyRequest $request): JsonResponse
    {
        abort_if($request->user()->pharmacy === null, 404, 'Register your pharmacy first.');
        $this->pharmacies->saveProfile($request->user(), $request->safe()->except('logo'), $request->file('logo'));

        return ApiResponseService::success($this->present($request->user()), 'Pharmacy details saved.');
    }

    public function storePharmacist(SavePharmacistRequest $request): JsonResponse
    {
        $pharmacist = $this->pharmacies->addPharmacist(
            $request->user()->pharmacy,
            $request->safe()->except('registration_document'),
            $request->file('registration_document'),
        );

        return ApiResponseService::success($this->pharmacist($pharmacist), 'Pharmacist added. An administrator will check the certificate.', 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(User $user): array
    {
        $pharmacy = $user->pharmacy()->with(['address', 'licenses', 'pharmacists'])->firstOrFail();

        return [
            ...$pharmacy->only(['id', 'name', 'phone', 'email', 'description', 'status', 'rejection_reason', 'expiry_alert_days']),
            'logo'    => $pharmacy->logo ? Storage::disk('public')->url($pharmacy->logo) : null,
            'address' => $pharmacy->address?->only([
                'address_line_1', 'address_line_2', 'division', 'district', 'upazila', 'union', 'postal_code', 'latitude', 'longitude',
            ]),
            'licenses' => $pharmacy->licenses->map(fn (PharmacyLicense $license): array => [
                ...$license->only(['id', 'license_number', 'license_type', 'status', 'rejection_reason']),
                'issued_date' => $license->issued_date?->toDateString(),
                'expiry_date' => $license->expiry_date?->toDateString(),
            ])->all(),
            'pharmacists' => $pharmacy->pharmacists->map(fn (Pharmacist $pharmacist): array => $this->pharmacist($pharmacist))->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function pharmacist(Pharmacist $pharmacist): array
    {
        return $pharmacist->only(['id', 'name', 'registration_number', 'phone', 'email', 'qualification', 'is_primary', 'status', 'rejection_reason']);
    }
}
