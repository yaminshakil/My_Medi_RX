<?php

namespace Database\Factories;

use App\Models\PharmacyInventoryItem;
use App\Models\PharmacyStockBatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PharmacyStockBatch>
 */
class PharmacyStockBatchFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pharmacy_inventory_item_id' => PharmacyInventoryItem::factory(),
            'batch_number'               => fake()->unique()->bothify('B-####'),
            'expiry_date'                => today()->addYear(),
            'quantity'                   => 10,
        ];
    }
}
