<?php

namespace App\Services;

use App\Exceptions\PharmacyOperationException;
use App\Models\PharmacyInventoryItem;
use App\Models\User;
use App\Services\Pharmacy\PharmacyStockService;
use Illuminate\Validation\ValidationException;

class PharmacyInventoryAdminService
{
    /** Why stock can go up or down by hand. */
    public const REASONS = [
        'increase' => ['correction', 'customer_return'],
        'decrease' => ['correction', 'damaged', 'expired', 'supplier_return'],
    ];

    public function __construct(private PharmacyStockService $stock) {}

    /**
     * @param  array{reason?: string|null, batch_id?: int|null, supplier_id?: int|null, note?: string|null}  $details
     */
    public function adjustStock(
        PharmacyInventoryItem $inventoryItem,
        string $direction,
        int $quantity,
        ?User $user = null,
        array $details = [],
    ): PharmacyInventoryItem {
        $type = $details['reason'] ?? 'correction';

        try {
            return $direction === 'increase'
                ? $this->stock->add($inventoryItem, $quantity, $type, $user, $details)
                : $this->stock->remove($inventoryItem, $quantity, $type, $user, $details);
        } catch (PharmacyOperationException $exception) {
            throw ValidationException::withMessages([
                'quantity' => $direction === 'increase'
                    ? $exception->getMessage()
                    : 'The decrease quantity cannot exceed the available stock.',
            ]);
        }
    }
}
