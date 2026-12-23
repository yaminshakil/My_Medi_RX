<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PregnancyTip extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'title',
        'description',
        'icon',
        'color_hex',
        'trimester',
        'week_start',
        'week_end',
        'sort_order',
        'is_published',
        'source_reference',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'trimester'    => 'integer',
            'week_start'   => 'integer',
            'week_end'     => 'integer',
        ];
    }
}
