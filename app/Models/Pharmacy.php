<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Pharmacy extends Model
{
    use HasFactory;
    use SoftDeletes;

    /** Set by the database: 1 until deleted, so a deleted row does not block a new one. */
    protected $hidden = ['live'];

    protected $fillable = [
        'user_id',
        'name',
        'slug',
        'phone',
        'email',
        'description',
        'logo',
        'expiry_alert_days',
        'status',
        'verified_at',
        'verified_by',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'verified_at'       => 'datetime',
            'expiry_alert_days' => 'integer',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    protected static function booted(): void
    {
        // What belongs to the shop leaves the lists with it; sales and past orders stay.
        static::deleted(function (Pharmacy $pharmacy): void {
            if ($pharmacy->isForceDeleting()) {
                return;
            }

            $pharmacy->inventoryItems()->delete();
            $pharmacy->licenses()->delete();
            $pharmacy->pharmacists()->delete();
            $pharmacy->suppliers()->delete();
            $pharmacy->prescriptionOrders()->whereIn('status', ['received', 'processing'])->update([
                'status'        => 'cancelled',
                'cancelled_at'  => now(),
                'cancelled_by'  => 'pharmacy',
                'cancel_reason' => 'This pharmacy has closed.',
            ]);
        });
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function address(): HasOne
    {
        return $this->hasOne(PharmacyAddress::class);
    }

    public function licenses(): HasMany
    {
        return $this->hasMany(PharmacyLicense::class);
    }

    public function pharmacists(): HasMany
    {
        return $this->hasMany(Pharmacist::class);
    }

    public function inventoryItems(): HasMany
    {
        return $this->hasMany(PharmacyInventoryItem::class);
    }

    public function suppliers(): HasMany
    {
        return $this->hasMany(PharmacySupplier::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(PharmacyStockMovement::class);
    }

    public function prescriptionOrders(): HasMany
    {
        return $this->hasMany(PharmacyPrescriptionOrder::class);
    }

    public function dispenses(): HasMany
    {
        return $this->hasMany(PharmacyDispense::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by')->withTrashed();
    }

    /*
    |--------------------------------------------------------------------------
    | Status Helpers
    |--------------------------------------------------------------------------
    */

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', 'approved');
    }

    public function scopeRejected(Builder $query): Builder
    {
        return $query->where('status', 'rejected');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'approved');
    }
}
