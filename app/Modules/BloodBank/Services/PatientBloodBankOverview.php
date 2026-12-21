<?php

namespace App\Modules\BloodBank\Services;

use App\Models\Hospital;
use App\Models\User;
use App\Modules\BloodBank\Enums\BloodComponent;
use App\Modules\BloodBank\Enums\BloodGroup;
use App\Modules\BloodBank\Enums\EmergencyStatus;
use App\Modules\BloodBank\Models\BloodBag;
use App\Modules\BloodBank\Models\BloodDonor;
use App\Modules\BloodBank\Models\EmergencyRequest;
use App\Modules\BloodBank\Support\LookupOptions;

/** What a patient sees: blood banks with live stock, their own requests and their donor profile. */
class PatientBloodBankOverview
{
    /**
     * @return array<string, mixed>
     */
    public function forUser(User $user): array
    {
        $hospitals = Hospital::query()
            ->where('verification_status', 'approved')
            ->whereHas('bloodBankStorageUnits', fn ($query) => $query->where('is_active', true))
            ->orderBy('hospital_name')
            ->get([
                'id',
                'hospital_name',
                'address',
                'mobile_number',
                'phone_number',
                'emergency_contact',
                'latitude',
                'longitude',
            ]);

        $availability = BloodBag::query()
            ->join('bb_storage_units', 'bb_blood_bags.storage_unit_id', '=', 'bb_storage_units.id')
            ->whereNotNull('bb_storage_units.hospital_id')
            ->where('bb_storage_units.is_active', true)
            ->where('bb_blood_bags.status', 'available')
            ->where('bb_blood_bags.expires_at', '>', now())
            ->selectRaw('bb_storage_units.hospital_id, bb_blood_bags.blood_group, bb_blood_bags.component, COUNT(*) AS units')
            ->groupBy('bb_storage_units.hospital_id', 'bb_blood_bags.blood_group', 'bb_blood_bags.component')
            ->get()
            ->groupBy('hospital_id');

        $banks = $hospitals->map(function (Hospital $hospital) use ($availability): array {
            $counts = $availability->get($hospital->id, collect())
                ->mapWithKeys(fn ($row): array => [
                    $row->blood_group->value.'|'.$row->component->value => (int) $row->units,
                ]);
            $stock = [];

            foreach (BloodGroup::values() as $group) {
                foreach (BloodComponent::cases() as $component) {
                    $stock[$group][$component->value] = $counts->get($group.'|'.$component->value, 0);
                }
            }

            return [
                'id'           => $hospital->id,
                'name'         => $hospital->hospital_name,
                'address'      => $hospital->address,
                'phone'        => $hospital->emergency_contact ?: $hospital->mobile_number ?: $hospital->phone_number,
                'latitude'     => $hospital->latitude,
                'longitude'    => $hospital->longitude,
                'availability' => $stock,
            ];
        });

        $requests = EmergencyRequest::query()
            ->with([
                'hospital:id,hospital_name',
                'donors' => fn ($query) => $query->wherePivot('response', 'accepted'),
            ])
            ->where('requested_by', $user->id)
            ->latest('broadcast_at')
            ->limit(10)
            ->get()
            ->map(fn (EmergencyRequest $emergencyRequest): array => [
                'id'           => $emergencyRequest->id,
                'reference'    => $emergencyRequest->reference,
                'hospital'     => $emergencyRequest->hospital?->hospital_name,
                'blood_group'  => $emergencyRequest->blood_group->value,
                'component'    => $emergencyRequest->component->label(),
                'units_needed' => $emergencyRequest->units_needed,
                'status'       => $emergencyRequest->isOpen()
                    ? EmergencyStatus::Open->value
                    : ($emergencyRequest->status === EmergencyStatus::Open
                        ? 'expired'
                        : $emergencyRequest->status->value),
                'donors_notified_count' => $emergencyRequest->donors_notified_count,
                'broadcast_at'          => $emergencyRequest->broadcast_at->toIso8601String(),
                'donors'                => $emergencyRequest->donors
                    ->sortBy(fn ($donor) => $donor->pivot->distance_km)
                    ->map(fn ($donor): array => [
                        'id'          => $donor->id,
                        'name'        => $donor->name,
                        'phone'       => $donor->phone,
                        'blood_group' => $donor->blood_group->value,
                        'distance_km' => (float) $donor->pivot->distance_km,
                    ])->values(),
            ]);

        return [
            'banks'    => $banks->values(),
            'requests' => $requests->values(),
            'donor'    => BloodDonor::query()->where('user_id', $user->id)->first([
                'id',
                'name',
                'phone',
                'blood_group',
                'city',
                'is_verified',
                'is_available',
            ]),
            'options' => [
                'groups'     => LookupOptions::groups(),
                'components' => LookupOptions::components(),
                'urgencies'  => LookupOptions::urgencies(),
            ],
            'defaults' => [
                'radius_km'     => config('blood-bank.emergency.default_radius_km'),
                'max_radius_km' => config('blood-bank.emergency.max_radius_km'),
            ],
        ];
    }
}
