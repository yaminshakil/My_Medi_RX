<?php

namespace Database\Factories;

use App\Models\PharmacyInventoryItem;
use App\Models\PharmacyStockMovement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PharmacyStockMovement>
 */
class PharmacyStockMovementFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pharmacy_inventory_item_id' => PharmacyInventoryItem::factory(),
            'pharmacy_id'                => fn (array $attributes): int => PharmacyInventoryItem::query()->findOrFail($attributes['pharmacy_inventory_item_id'])->pharmacy_id,
            'type'                       => 'purchase',
            'quantity'                   => 10,
            'balance_after'              => 10,
        ];
    }
}
