<?php

namespace App\Services\Patients;

use App\Models\Patient; // adjust if using another model
use Carbon\Carbon;

class PatientNumberService
{
    public function generate()
    {
        $datePart = Carbon::now()->format('Ymd');

        // Count today's ptients
        $countToday = Patient::withTrashed()->whereDate('created_at', Carbon::today())->count() + 1;

        // The count can point at a number in use, as when a record of today was removed for good
        do {
            $number = "P-{$datePart}-".str_pad((string) $countToday++, 4, '0', STR_PAD_LEFT);
        } while (Patient::withTrashed()->where('patient_number', $number)->exists());

        return $number;
    }
}
