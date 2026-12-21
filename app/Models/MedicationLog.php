<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicationLog extends Model
{
    /** How long after its time a dose can still be marked as taken. */
    public const MINUTES_UNTIL_MISSED = 120;

    protected $fillable = [
        'patient_id',
        'patient_medication_id',
        'medication_schedule_id',
        'scheduled_date',
        'scheduled_at',
        'taken_at',
        'status',
        'snoozed_until',
        'reminded_at',
        'notes',
    ];

    protected $casts = [
        'scheduled_date' => 'date',
        'scheduled_at'   => 'datetime',
        'taken_at'       => 'datetime',
        'snoozed_until'  => 'datetime',
        'reminded_at'    => 'datetime',
    ];

    /**
     * Doses whose time has come, and doses taken ahead of time.
     */
    public function scopeDueOrTaken(Builder $query): void
    {
        $query->where(fn (Builder $dose) => $dose->where('scheduled_at', '<=', now())->orWhere('status', 'taken'));
    }

    /**
     * Doses nobody answered in time.
     */
    public function scopeOverdue(Builder $query): void
    {
        $cutoff = now()->subMinutes(self::MINUTES_UNTIL_MISSED);

        $query->where(fn (Builder $overdue) => $overdue
            ->where(fn (Builder $dose) => $dose->where('status', 'upcoming')->where('scheduled_at', '<', $cutoff))
            ->orWhere(fn (Builder $dose) => $dose->where('status', 'snoozed')->where('snoozed_until', '<', $cutoff)));
    }

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function medication()
    {
        return $this->belongsTo(
            PatientMedication::class,
            'patient_medication_id'
        );
    }

    public function schedule()
    {
        return $this->belongsTo(
            MedicationSchedule::class,
            'medication_schedule_id'
        );
    }

    public function patientMedication(): BelongsTo
    {
        return $this->belongsTo(
            PatientMedication::class,
            'patient_medication_id'
        );
    }
}
