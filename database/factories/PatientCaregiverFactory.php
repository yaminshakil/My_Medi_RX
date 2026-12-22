<?php

namespace Database\Factories;

use App\Models\Patient;
use App\Models\PatientCaregiver;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PatientCaregiver>
 */
class PatientCaregiverFactory extends Factory
{
    /**
     * Define an invitation nobody has accepted yet.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'patient_id'   => Patient::factory(),
            'email'        => fake()->unique()->safeEmail(),
            'relationship' => 'Daughter',
        ];
    }

    public function acceptedBy(User $user): static
    {
        return $this->state(fn (): array => ['user_id' => $user->id, 'email' => $user->email, 'accepted_at' => now()]);
    }
}
