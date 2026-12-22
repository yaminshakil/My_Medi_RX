<?php

namespace App\Modules\BloodBank\Repositories\Eloquent;

use App\Models\Hospital;
use App\Modules\BloodBank\Models\Patient;
use App\Modules\BloodBank\Repositories\Contracts\PatientRepositoryInterface;
use App\Services\Hospitals\HospitalPatients;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class PatientRepository implements PatientRepositoryInterface
{
    public function search(string $term, int $limit = 8): Collection
    {
        return Patient::query()
            ->tap($this->ownPatients(...))
            ->where(fn ($q) => $q
                ->where('name', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%")
                ->orWhere('patient_number', 'like', "%{$term}%"))
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    public function find(int $id): ?Patient
    {
        return Patient::query()->tap($this->ownPatients(...))->find($id);
    }

    public function findOrFail(int $id): Patient
    {
        return Patient::query()->tap($this->ownPatients(...))->findOrFail($id);
    }

    /**
     * Blood is given to people the hospital already treats, so nobody can read
     * through every patient on the platform from here.
     *
     * @param  Builder<Patient>  $query
     */
    private function ownPatients(Builder $query): void
    {
        $user = Auth::user();

        if ($user !== null && ! $user->hasRole('Admin')) {
            $query->when(
                $user->hospital,
                fn (Builder $patients, Hospital $hospital) => $patients->whereIn('id', app(HospitalPatients::class)->knownIds($hospital)),
                fn (Builder $patients) => $patients->whereRaw('1 = 0'),
            );
        }
    }
}
