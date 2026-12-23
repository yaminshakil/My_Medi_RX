<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * A structured discharge summary. A draft can still be edited; once finalized
 * it is locked and can only be printed.
 */
class DischargeSummary extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_FINALIZED = 'finalized';

    /**
     * @var array<string, string>
     */
    public const CONDITIONS = [
        'improved'               => 'Improved',
        'stable'                 => 'Stable',
        'unchanged'              => 'Unchanged',
        'referred'               => 'Referred to another facility',
        'against_medical_advice' => 'Left against medical advice',
        'deceased'               => 'Deceased',
    ];

    protected $fillable = [
        'hospital_id',
        'patient_id',
        'doctor_id',
        'department_id',
        'ward_bed',
        'admission_date',
        'discharge_date',
        'admission_diagnosis',
        'final_diagnosis',
        'presenting_complaints',
        'hospital_course',
        'procedures',
        'investigations',
        'condition_at_discharge',
        'discharge_medications',
        'follow_up_instructions',
        'follow_up_date',
        'status',
        'finalized_at',
        'finalized_by',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'admission_date'        => 'date',
            'discharge_date'        => 'date',
            'follow_up_date'        => 'date',
            'finalized_at'          => 'datetime',
            'discharge_medications' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DischargeSummary $summary): void {
            $summary->uuid ??= (string) Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'doctor_id')->withTrashed();
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function finalizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by')->withTrashed();
    }

    public function isFinalized(): bool
    {
        return $this->status === self::STATUS_FINALIZED;
    }

    public function lengthOfStayDays(): int
    {
        return max(1, (int) $this->admission_date->diffInDays($this->discharge_date));
    }

    public function conditionLabel(): string
    {
        return self::CONDITIONS[$this->condition_at_discharge] ?? Str::headline($this->condition_at_discharge);
    }
}
