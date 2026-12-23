<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PregnancyWeeklyHighlight extends Model
{
    use SoftDeletes;

    /** Set by the database: 1 until deleted, so a deleted row does not block a new one. */
    protected $hidden = ['live'];

    protected $fillable = [
        'week',
        'fruit_name',
        'approx_length_cm',
        'approx_weight_grams',
        'description',
        'source_reference',
        'source_version',
        'is_published',
    ];

    protected function casts(): array
    {
        return [
            'approx_length_cm'    => 'decimal:2',
            'approx_weight_grams' => 'integer',
            'is_published'        => 'boolean',
        ];
    }
}
