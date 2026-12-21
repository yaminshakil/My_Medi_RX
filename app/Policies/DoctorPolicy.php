<?php

namespace App\Policies;

use App\Models\Doctor;
use App\Models\User;

class DoctorPolicy
{
    /**
     * Admins may delete any doctor. A doctor may only delete their own profile.
     */
    public function delete(User $user, Doctor $doctor): bool
    {
        return $user->hasRole('Admin') || (int) $doctor->user_id === (int) $user->id;
    }
}
