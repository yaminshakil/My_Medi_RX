<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PharmacyPrescriptionOrder extends Model
{
    protected $fillable = [
        'pharmacy_id',
        'prescription_id',
        'status',
        'received_at',
        'processing_at',
        'dispensed_at',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'received_at'   => 'datetime',
            'dispensed_at'  => 'datetime',
            'processing_at' => 'datetime',
            'cancelled_at'  => 'datetime',
        ];
    }

    public function pharmacy(): BelongsTo
    {
        return $this->belongsTo(Pharmacy::class)->withTrashed();
    }

    public function prescription(): BelongsTo
    {
        // The pharmacy keeps its record even after the doctor removes the prescription.
        return $this->belongsTo(Prescription::class)->withTrashed();
    }

    public function dispenses(): HasMany
    {
        return $this->hasMany(PharmacyDispense::class);
    }
}
