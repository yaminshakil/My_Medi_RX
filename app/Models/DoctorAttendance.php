<?php

namespace App\Models;

use Database\Factories\DoctorAttendanceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One visit of a doctor to a hospital, confirmed by location and fingerprint or face.
 */
class DoctorAttendance extends Model
{
    /** @use HasFactory<DoctorAttendanceFactory> */
    use HasFactory;

    protected $fillable = [
        'doctor_id', 'hospital_id',
        'checked_in_at', 'check_in_distance', 'check_in_accuracy',
        'checked_out_at', 'check_out_distance', 'check_out_accuracy',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'checked_in_at'  => 'datetime',
            'checked_out_at' => 'datetime',
        ];
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'doctor_id')->withTrashed();
    }

    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class);
    }
}
