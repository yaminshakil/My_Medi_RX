<?php

namespace Database\Factories;

use App\Models\DoctorAttendance;
use App\Models\Hospital;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DoctorAttendance>
 */
class DoctorAttendanceFactory extends Factory
{
    /**
     * Define a visit that is still open.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'doctor_id'         => User::factory(),
            'hospital_id'       => Hospital::factory(),
            'checked_in_at'     => now(),
            'check_in_distance' => 20,
            'check_in_accuracy' => 10,
        ];
    }
}
