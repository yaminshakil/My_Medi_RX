<?php

namespace App\Models;

use Database\Factories\PharmacySupplierFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PharmacySupplier extends Model
{
    /** @use HasFactory<PharmacySupplierFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = ['pharmacy_id', 'company_name', 'agent_name', 'phone', 'email', 'address', 'notes', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function pharmacy(): BelongsTo
    {
        return $this->belongsTo(Pharmacy::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(PharmacyStockMovement::class);
    }
}
