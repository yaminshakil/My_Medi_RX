<?php

namespace Database\Factories;

use App\Enums\PatientDocumentCategory;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\PatientDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PatientDocument>
 */
class PatientDocumentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->slug(2).'.pdf';

        return [
            'hospital_id'   => Hospital::factory(),
            'patient_id'    => Patient::factory(),
            'category'      => PatientDocumentCategory::LabReport,
            'title'         => fake()->randomElement(['CBC', 'Lipid profile', 'Chest X-ray', 'HbA1c']),
            'document_date' => fake()->dateTimeBetween('-1 year'),
            'disk'          => 'local',
            'file_path'     => 'patient-documents/test/'.$name,
            'original_name' => $name,
            'mime_type'     => 'application/pdf',
            'file_size'     => fake()->numberBetween(10_000, 900_000),
        ];
    }
}
