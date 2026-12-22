<?php

namespace Database\Factories;

use App\Models\Pharmacy;
use App\Models\PharmacyInventoryItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PharmacyInventoryItem>
 */
class PharmacyInventoryItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pharmacy_id'    => Pharmacy::factory(),
            'medicine_name'  => fake()->unique()->word(),
            'strength'       => '500 mg',
            'dosage_form'    => 'tablet',
            'regular_price'  => 10,
            'stock_quantity' => 0,
            'reorder_level'  => 5,
        ];
    }
}
