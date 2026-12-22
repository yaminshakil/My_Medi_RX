<?php

namespace App\Models;

use Database\Factories\PatientCaregiverFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A family member or caregiver who may look at, but never change, a patient's
 * active prescriptions and medicine times. Counts only once accepted.
 */
class PatientCaregiver extends Model
{
    /** @use HasFactory<PatientCaregiverFactory> */
    use HasFactory;

    protected $fillable = ['patient_id', 'user_id', 'email', 'relationship', 'accepted_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
