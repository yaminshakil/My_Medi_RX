<?php

namespace Database\Factories;

use App\Models\DoctorVerificationDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DoctorVerificationDocument>
 */
class DoctorVerificationDocumentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'document_type' => 'bmdc_certificate',
            'original_name' => 'certificate.pdf',
            'path'          => 'doctor-verification/certificate.pdf',
        ];
    }
}
