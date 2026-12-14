<?php

namespace Database\Factories;

use App\Enums\MedicalHistoryCategory;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\PatientMedicalHistory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PatientMedicalHistory>
 */
class PatientMedicalHistoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'patient_id'  => Patient::factory(),
            'hospital_id' => Hospital::factory(),
            'category'    => MedicalHistoryCategory::ChronicCondition,
            'title'       => fake()->randomElement(['Type 2 diabetes', 'Hypertension', 'Asthma', 'Hypothyroidism']),
            'status'      => 'active',
            'since_year'  => fake()->numberBetween(2005, 2025),
        ];
    }

    public function allergy(string $title = 'Penicillin', string $severity = 'severe'): static
    {
        return $this->state(fn (): array => [
            'category'   => MedicalHistoryCategory::Allergy,
            'title'      => $title,
            'severity'   => $severity,
            'since_year' => null,
        ]);
    }

    public function resolved(): static
    {
        return $this->state(fn (): array => ['status' => 'resolved']);
    }
}
