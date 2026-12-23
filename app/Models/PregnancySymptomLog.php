<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PregnancySymptomLog extends Model
{
    use SoftDeletes;

    /** Set by the database: 1 until deleted, so a deleted row does not block a new one. */
    protected $hidden = ['live'];

    protected $fillable = [
        'uuid',
        'pregnancy_profile_id',
        'date',
        'symptoms',
        'mood',
        'fetal_kick_count',
        'water_intake_liters',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'date'                => 'date',
            'symptoms'            => 'array',
            'fetal_kick_count'    => 'integer',
            'water_intake_liters' => 'decimal:2',
        ];
    }

    public function pregnancyProfile(): BelongsTo
    {
        return $this->belongsTo(PregnancyProfile::class);
    }
}
