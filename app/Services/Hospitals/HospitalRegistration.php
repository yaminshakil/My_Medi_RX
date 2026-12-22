<?php

namespace App\Services\Hospitals;

use App\Models\Hospital;
use App\Models\User;
use App\Notifications\HospitalSubmitted;
use Illuminate\Support\Facades\Notification;

class HospitalRegistration
{
    /** Puts a hospital that waits for a decision in every administrator's notifications. */
    public function tellAdmins(Hospital $hospital): void
    {
        Notification::send(
            User::query()->whereHas('roles', fn ($query) => $query->where('name', 'Admin'))->get(),
            new HospitalSubmitted($hospital),
        );
    }
}
