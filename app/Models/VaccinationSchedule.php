<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class VaccinationSchedule extends Model
{
    use SoftDeletes;

    /** Set by the database: 1 until deleted, so a deleted row does not block a new one. */
    protected $hidden = ['live'];

    protected $fillable = [
        'vaccine_id',
        'schedule_name',
        'audience',
        'dose_number',
        'recommended_age_days',
        'interval_days',
        'notes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active'            => 'boolean',
            'dose_number'          => 'integer',
            'recommended_age_days' => 'integer',
            'interval_days'        => 'integer',
        ];
    }

    public function vaccine()
    {
        return $this->belongsTo(Vaccine::class);
    }

    public function records()
    {
        return $this->hasMany(
            VaccinationRecord::class,
            'vaccination_schedule_id'
        );
    }
}
