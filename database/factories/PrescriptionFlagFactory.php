<?php

namespace Database\Factories;

use App\Models\Prescription;
use App\Models\PrescriptionFlag;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PrescriptionFlag>
 */
class PrescriptionFlagFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'prescription_id' => Prescription::factory(),
            'rule'            => 'many_medicines',
            'severity'        => 'low',
            'reason'          => fake()->sentence(),
        ];
    }
}
