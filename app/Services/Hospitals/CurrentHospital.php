<?php

namespace App\Services\Hospitals;

use App\Models\Hospital;
use App\Models\User;
use Illuminate\Http\Request;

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

        $ownHospital = $user->workplace();

        abort_if($requestedHospitalId !== null && $requestedHospitalId !== $ownHospital?->id, 404);

        return $ownHospital;
    }

    /** The hospital chosen by "hospital_id" in the request, or the user's own. */
    public function fromRequest(Request $request): ?Hospital
    {
        return $this->resolve($request->user(), $request->filled('hospital_id') ? $request->integer('hospital_id') : null);
    }

    /**
     * What an administrator may switch between; a hospital account has no choice.
     *
     * @return list<array{id: int, hospital_name: string}>
     */
    public function choices(User $user): array
    {
        return $user->hasRole('Admin')
            ? Hospital::query()->orderBy('hospital_name')->get(['id', 'hospital_name'])->map->only(['id', 'hospital_name'])->all()
            : [];
    }

    /**
     * Stops a user from acting on a record of a hospital they may not see.
     */
    public function authorizeFor(User $user, ?int $hospitalId): void
    {
        if ($user->hasRole('Admin')) {
            return;
        }

        abort_unless($hospitalId !== null && $user->workplace()?->id === $hospitalId, 404);
    }
}
