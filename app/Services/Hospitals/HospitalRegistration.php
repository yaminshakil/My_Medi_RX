<?php

namespace App\Services\Hospitals;

use App\Models\Hospital;
use App\Notifications\HospitalSubmitted;
use App\Services\Admin\Staff;
use Illuminate\Support\Facades\Notification;

class HospitalRegistration
{
    /** Puts a hospital that waits for a decision in every administrator's notifications. */
    public function tellAdmins(Hospital $hospital): void
    {
        Notification::send(
            Staff::whoCan('staff.facilities.verify'),
            new HospitalSubmitted($hospital),
        );
    }
}
