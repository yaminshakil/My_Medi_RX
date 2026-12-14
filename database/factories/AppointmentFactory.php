<?php

namespace Database\Factories;

use App\Models\Appointment;
use App\Models\DoctorChamber;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'appointment_number' => 'APT-'.fake()->unique()->numerify('########'),
            'chamber_id'         => DoctorChamber::factory(),
            'doctor_id'          => fn (array $attributes): int => DoctorChamber::query()->findOrFail($attributes['chamber_id'])->doctor_id,
            'patient_id'         => Patient::factory(),
            'appointment_date'   => today(),
            'status'             => 'pending',
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (): array => ['status' => 'completed']);
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => ['status' => 'cancelled']);
    }

    public function noShow(): static
    {
        return $this->state(fn (): array => ['status' => 'absent']);
    }

    public function confirmed(): static
    {
        return $this->state(fn (): array => ['status' => 'confirmed']);
    }
}
