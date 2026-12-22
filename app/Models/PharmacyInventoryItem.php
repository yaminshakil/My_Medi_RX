<?php

namespace App\Models;

use Database\Factories\PharmacyInventoryItemFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PharmacyInventoryItem extends Model
{
    /** @use HasFactory<PharmacyInventoryItemFactory> */
    use HasFactory;

    protected $fillable = [
        'pharmacy_id',
        'medicine_name',
        'generic_name',
        'strength',
        'dosage_form',
        'manufacturer',
        'regular_price',
        'discount_percentage',
        'stock_quantity',
        'reorder_level',
        'expiry_date',
        'low_stock_alerted_at',
    ];

    protected function casts(): array
    {
        return [
            'stock_quantity'       => 'integer',
            'reorder_level'        => 'integer',
            'regular_price'        => 'decimal:2',
            'discount_percentage'  => 'decimal:2',
            'expiry_date'          => 'date',
            'low_stock_alerted_at' => 'datetime',
        ];
    }

    public function pharmacy(): BelongsTo
    {
        return $this->belongsTo(Pharmacy::class);
    }

    /**
     * Has units that expire within the given number of days.
     *
     * @param  Builder<PharmacyInventoryItem>  $query
     */
    public function scopeExpiringWithin(Builder $query, int $days): void
    {
        $range = [today()->toDateString(), today()->addDays($days)->toDateString()];
        $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->whereDate('expiry_date', '>=', $range[0])->whereDate('expiry_date', '<=', $range[1]))
            ->orWhereHas('batches', fn (Builder $query) => $query->where('quantity', '>', 0)
                ->whereDate('expiry_date', '>=', $range[0])->whereDate('expiry_date', '<=', $range[1])));
    }

    /**
     * @param  Builder<PharmacyInventoryItem>  $query
     */
    public function scopeExpired(Builder $query): void
    {
        $query->whereNotNull('expiry_date')->whereDate('expiry_date', '<', today()->toDateString());
    }

    public function batches(): HasMany
    {
        return $this->hasMany(PharmacyStockBatch::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(PharmacyStockMovement::class);
    }

    public function dispenses(): HasMany
    {
        return $this->hasMany(PharmacyDispense::class);
    }
}
