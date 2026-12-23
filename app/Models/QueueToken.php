<?php

namespace App\Models;

use App\Enums\QueueTokenStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QueueToken extends Model
{
    use HasFactory;

    public const PRIORITY_NORMAL = 'normal';

    public const PRIORITY_URGENT = 'urgent';

    protected $fillable = [
        'hospital_id',
        'chamber_id',
        'doctor_id',
        'patient_id',
        'appointment_id',
        'queue_date',
        'token_number',
        'priority',
        'status',
        'room_label',
        'notes',
        'checked_in_at',
        'called_at',
        'started_at',
        'finished_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'queue_date'    => 'date',
            'status'        => QueueTokenStatus::class,
            'checked_in_at' => 'datetime',
            'called_at'     => 'datetime',
            'started_at'    => 'datetime',
            'finished_at'   => 'datetime',
        ];
    }

    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class);
    }

    public function chamber(): BelongsTo
    {
        return $this->belongsTo(DoctorChamber::class, 'chamber_id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'doctor_id')->withTrashed();
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /**
     * Tokens of one hospital for one day.
     */
    public function scopeForHospitalDay(Builder $query, Hospital $hospital, string $date): Builder
    {
        return $query->where('hospital_id', $hospital->id)->whereDate('queue_date', $date);
    }
}
