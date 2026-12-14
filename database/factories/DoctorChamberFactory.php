<?php

namespace Database\Factories;

use App\Models\DoctorChamber;
use App\Models\Hospital;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DoctorChamber>
 */
class DoctorChamberFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hospital_id'  => Hospital::factory(),
            'doctor_id'    => User::factory(),
            'user_id'      => fn (array $attributes): int => $attributes['doctor_id'],
            'name'         => fake()->words(2, true).' Chamber',
            'city'         => fake()->city(),
            'address'      => fake()->streetAddress(),
            'header_left'  => '',
            'header_right' => '',
            'footer_info'  => '',
            'schedules'    => [],
            'fee'          => 500,
            'followup_fee' => 300,
        ];
    }
}
