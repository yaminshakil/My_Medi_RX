<?php

namespace Database\Factories;

use App\Models\ClinicalNote;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClinicalNote>
 */
class ClinicalNoteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'doctor_id'  => User::factory(),
            'patient_id' => Patient::factory(),
            'note'       => fake()->sentence(),
        ];
    }
}
