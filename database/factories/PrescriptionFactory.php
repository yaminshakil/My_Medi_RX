<?php

namespace Database\Factories;

use App\Models\DoctorChamber;
use App\Models\Patient;
use App\Models\Prescription;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Prescription>
 */
class PrescriptionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'prescription_number' => 'RX-'.fake()->unique()->numerify('########'),
            'chamber_id'          => DoctorChamber::factory(),
            'doctor_id'           => fn (array $attributes): int => DoctorChamber::query()->findOrFail($attributes['chamber_id'])->doctor_id,
            'patient_id'          => Patient::factory(),
            'header_left'         => '',
            'header_right'        => '',
            'footer_info'         => '',
        ];
    }
}
