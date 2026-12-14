<?php

namespace App\Services\Hospitals;

use App\Models\Hospital;
use App\Models\User;

/**
 * Decides which hospital a hospital-facing page works on.
 *
 * Admins may pick any hospital (the first one by name when none is chosen).
 * A hospital account only ever gets its own hospital; asking for another one
 * is answered with 404 so it cannot learn which hospital ids exist.
 */
class CurrentHospital
{
    public function resolve(User $user, ?int $requestedHospitalId): ?Hospital
    {
        if ($user->hasRole('Admin')) {
            return $requestedHospitalId !== null
                ? Hospital::query()->findOrFail($requestedHospitalId)
                : Hospital::query()->orderBy('hospital_name')->first();
        }

        $ownHospital = $user->hospital;

        abort_if($requestedHospitalId !== null && $requestedHospitalId !== $ownHospital?->id, 404);

        return $ownHospital;
    }

    /**
     * Stops a user from acting on a record of a hospital they may not see.
     */
    public function authorizeFor(User $user, int $hospitalId): void
    {
        if ($user->hasRole('Admin')) {
            return;
        }

        abort_unless($user->hospital?->id === $hospitalId, 404);
    }
}
