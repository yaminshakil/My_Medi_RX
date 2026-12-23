<?php

namespace App\Models;

use App\Enums\MedicalHistoryCategory;
use Database\Factories\PatientMedicalHistoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One entry of a patient's long-term history: a chronic condition, allergy,
 * past surgery, family history or habit. Shared by every hospital that can
 * open the patient's record; only the hospital that recorded it may change it.
 */
class PatientMedicalHistory extends Model
{
    /** @use HasFactory<PatientMedicalHistoryFactory> */
    use HasFactory, SoftDeletes;

    public const STATUSES = ['active' => 'Active', 'controlled' => 'Controlled', 'resolved' => 'Resolved'];

    public const SEVERITIES = ['mild' => 'Mild', 'moderate' => 'Moderate', 'severe' => 'Severe'];

    protected $fillable = [
        'patient_id', 'hospital_id', 'category', 'title', 'status', 'severity',
        'since_year', 'notes', 'recorded_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'category'   => MedicalHistoryCategory::class,
            'since_year' => 'integer',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }
}
