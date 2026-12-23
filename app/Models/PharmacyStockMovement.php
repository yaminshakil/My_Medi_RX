<?php

namespace App\Models;

use Database\Factories\PharmacyStockMovementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of the stock history. Lines are only ever added, never changed. */
class PharmacyStockMovement extends Model
{
    /** @use HasFactory<PharmacyStockMovementFactory> */
    use HasFactory;

    public const TYPES = [
        'opening', 'purchase', 'dispensed', 'correction', 'import',
        'customer_return', 'supplier_return', 'damaged', 'expired', 'batch_edit',
    ];

    protected $fillable = [
        'pharmacy_id', 'pharmacy_inventory_item_id', 'pharmacy_stock_batch_id', 'pharmacy_supplier_id',
        'pharmacy_prescription_order_id', 'user_id', 'type', 'quantity', 'balance_after', 'invoice_number', 'unit_cost', 'note',
    ];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'balance_after' => 'integer', 'unit_cost' => 'decimal:2'];
    }

    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(PharmacyInventoryItem::class, 'pharmacy_inventory_item_id')->withTrashed();
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(PharmacyStockBatch::class, 'pharmacy_stock_batch_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(PharmacySupplier::class, 'pharmacy_supplier_id')->withTrashed();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PharmacyPrescriptionOrder::class, 'pharmacy_prescription_order_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
