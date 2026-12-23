<?php

namespace App\Models;

use Database\Factories\PharmacyInventoryItemFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PharmacyInventoryItem extends Model
{
    /** @use HasFactory<PharmacyInventoryItemFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'pharmacy_id',
        'medicine_name',
        'generic_name',
        'strength',
        'dosage_form',
        'manufacturer',
        'regular_price',
        'discount_percentage',
        'discount_min_quantity',
        'discount_starts_on',
        'discount_ends_on',
        'stock_quantity',
        'reorder_level',
        'expiry_date',
        'low_stock_alerted_at',
    ];

    protected function casts(): array
    {
        return [
            'stock_quantity'        => 'integer',
            'reorder_level'         => 'integer',
            'regular_price'         => 'decimal:2',
            'discount_percentage'   => 'decimal:2',
            'discount_min_quantity' => 'integer',
            'discount_starts_on'    => 'date:Y-m-d',
            'discount_ends_on'      => 'date:Y-m-d',
            'expiry_date'           => 'date',
            'low_stock_alerted_at'  => 'datetime',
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
            ->where(fn (Builder $query) => $query->where('stock_quantity', '>', 0)->whereDate('expiry_date', '>=', $range[0])->whereDate('expiry_date', '<=', $range[1]))
            ->orWhereHas('batches', fn (Builder $query) => $query->where('quantity', '>', 0)
                ->whereDate('expiry_date', '>=', $range[0])->whereDate('expiry_date', '<=', $range[1])));
    }

    /**
     * @param  Builder<PharmacyInventoryItem>  $query
     */
    public function scopeExpired(Builder $query): void
    {
        $query->where('stock_quantity', '>', 0)->whereNotNull('expiry_date')->whereDate('expiry_date', '<', today()->toDateString());
    }

    /**
     * At or under its reorder level. A level of 0 means the pharmacy wants no warning.
     *
     * @param  Builder<PharmacyInventoryItem>  $query
     */
    public function scopeLowStock(Builder $query): void
    {
        $query->where('reorder_level', '>', 0)->whereColumn('stock_quantity', '<=', 'reorder_level');
    }

    /** Whether the discount runs today, whatever the quantity. */
    public function isDiscountRunning(): bool
    {
        return (float) $this->discount_percentage > 0
            && ! $this->discount_starts_on?->isFuture()
            && ! $this->discount_ends_on?->lt(today());
    }

    /** The discount somebody gets who buys this many units today. */
    public function discountFor(int $quantity): string
    {
        return $this->isDiscountRunning() && $quantity >= $this->discount_min_quantity ? $this->discount_percentage : '0.00';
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
