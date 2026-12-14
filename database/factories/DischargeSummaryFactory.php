<?php

namespace Database\Factories;

use App\Models\DischargeSummary;
use App\Models\Hospital;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DischargeSummary>
 */
class DischargeSummaryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $admitted = fake()->dateTimeBetween('-3 months', '-5 days');

        return [
            'hospital_id'            => Hospital::factory(),
            'patient_id'             => Patient::factory(),
            'admission_date'         => $admitted,
            'discharge_date'         => (clone $admitted)->modify('+4 days'),
            'final_diagnosis'        => 'Community-acquired pneumonia',
            'hospital_course'        => 'Treated with IV antibiotics and oxygen; improved steadily.',
            'condition_at_discharge' => 'improved',
            'discharge_medications'  => [
                ['name' => 'Amoxicillin 500 mg', 'dose' => '1 capsule', 'frequency' => '3 times daily', 'duration' => '5 days', 'instructions' => 'After meals'],
            ],
            'status' => DischargeSummary::STATUS_DRAFT,
        ];
    }

    public function finalized(): static
    {
        return $this->state(fn (): array => [
            'status'       => DischargeSummary::STATUS_FINALIZED,
            'finalized_at' => now(),
        ]);
    }
}
