<?php

namespace Database\Factories;

use App\Models\Pharmacy;
use App\Models\PharmacySupplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PharmacySupplier>
 */
class PharmacySupplierFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pharmacy_id'  => Pharmacy::factory(),
            'company_name' => fake()->company(),
            'agent_name'   => fake()->name(),
            'phone'        => '01722222222',
        ];
    }
}
