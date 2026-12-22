<?php

namespace App\Models;

use Database\Factories\PharmacyStockBatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PharmacyStockBatch extends Model
{
    /** @use HasFactory<PharmacyStockBatchFactory> */
    use HasFactory;

    protected $fillable = ['pharmacy_inventory_item_id', 'batch_number', 'expiry_date', 'quantity', 'expiry_alerted_at'];

    protected function casts(): array
    {
        return ['expiry_date' => 'date', 'quantity' => 'integer', 'expiry_alerted_at' => 'datetime'];
    }

    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(PharmacyInventoryItem::class, 'pharmacy_inventory_item_id');
    }

    public function isExpired(): bool
    {
        return $this->expiry_date !== null && $this->expiry_date->isBefore(today());
    }
}
