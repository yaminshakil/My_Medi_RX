<?php

namespace App\Services\Patients;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Gives a patient account the patient record that its medicines, vaccines and
 * dashboard hang on. The person fills in the details later.
 */
class PatientAccountService
{
    public function __construct(private readonly PatientNumberService $numbers) {}

    public function open(User $user): void
    {
        // A record that was deleted on purpose does not come back by itself.
        if (! $user->hasRole('Patient') || Patient::withTrashed()->where('user_id', $user->id)->exists()) {
            return;
        }

        // Two people registering at the same moment may be given the same patient number.
        retry(5, fn (): Patient => DB::transaction(fn (): Patient => Patient::query()->create([
            'user_id'        => $user->id,
            'patient_number' => $this->numbers->generate(),
            'name'           => trim((string) $user->name) ?: (string) $user->email,
            'email'          => $user->email,
            'phone'          => (string) $user->mobile,
            'age'            => '',
        ])), 50, fn (\Throwable $error): bool => $error instanceof UniqueConstraintViolationException);
    }
}
