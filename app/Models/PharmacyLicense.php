<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PharmacyLicense extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'pharmacy_id',
        'license_number',
        'license_type',
        'issued_date',
        'expiry_date',
        'document',
        'status',
        'verified_at',
        'verified_by',
        'rejection_reason',
        'expiry_warned_at',
    ];

    protected function casts(): array
    {
        return [
            'issued_date'      => 'date:Y-m-d',
            'expiry_date'      => 'date:Y-m-d',
            'verified_at'      => 'datetime',
            'expiry_warned_at' => 'datetime',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function pharmacy(): BelongsTo
    {
        return $this->belongsTo(Pharmacy::class);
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

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isVerified(): bool
    {
        return $this->status === 'verified';
    }

    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }

    public function isExpired(): bool
    {
        return $this->status === 'expired'
            || ($this->expiry_date && $this->expiry_date->isPast());
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeVerified(Builder $query): Builder
    {
        return $query->where('status', 'verified');
    }

    /** The type is free text in older records and in the phone app. */
    public function scopeDrug(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->where('license_type', 'like', '%drug%')
            ->orWhere('license_type', 'like', '%pharmacy%')
            ->orWhere('license_type', 'like', '%ড্রাগ%'));
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    public function scopeValid(Builder $query): Builder
    {
        return $query
            ->where('status', 'verified')
            ->where(function (Builder $query) {
                $query
                    ->whereNull('expiry_date')
                    ->orWhereDate('expiry_date', '>=', now()->toDateString());
            });
    }
}
