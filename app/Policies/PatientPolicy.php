<?php

namespace App\Policies;

use App\Models\Patient;
use App\Models\User;

class PatientPolicy
{
    /**
     * Clinic staff may open any patient's records; anyone else only those linked to their own account.
     */
    public function access(User $user, ?Patient $patient = null): bool
    {
        return $user->hasAnyRole(['Admin', 'Doctor', 'Assistant'])
            || ($patient?->user_id !== null && (int) $patient->user_id === (int) $user->id);
    }

    /**
     * Doctors look patients up; they do not add them.
     */
    public function register(User $user): bool
    {
        return $user->hasRole('Admin') || ! $user->hasRole('Doctor');
    }
}
