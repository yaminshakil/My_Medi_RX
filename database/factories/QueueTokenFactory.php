<?php

namespace Database\Factories;

use App\Enums\QueueTokenStatus;
use App\Models\DoctorChamber;
use App\Models\Patient;
use App\Models\QueueToken;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QueueToken>
 */
class QueueTokenFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'chamber_id'    => DoctorChamber::factory(),
            'hospital_id'   => fn (array $attributes): int => DoctorChamber::query()->findOrFail($attributes['chamber_id'])->hospital_id,
            'doctor_id'     => fn (array $attributes): int => DoctorChamber::query()->findOrFail($attributes['chamber_id'])->doctor_id,
            'patient_id'    => Patient::factory(),
            'queue_date'    => today(),
            'token_number'  => fake()->unique()->numberBetween(1, 5000),
            'priority'      => QueueToken::PRIORITY_NORMAL,
            'status'        => QueueTokenStatus::Waiting,
            'checked_in_at' => now(),
        ];
    }

    public function urgent(): static
    {
        return $this->state(fn (): array => ['priority' => QueueToken::PRIORITY_URGENT]);
    }

    public function called(): static
    {
        return $this->state(fn (): array => ['status' => QueueTokenStatus::Called, 'called_at' => now()]);
    }

    public function inConsultation(): static
    {
        return $this->state(fn (): array => ['status' => QueueTokenStatus::InConsultation, 'called_at' => now(), 'started_at' => now()]);
    }

    public function skipped(): static
    {
        return $this->state(fn (): array => ['status' => QueueTokenStatus::Skipped]);
    }
}
