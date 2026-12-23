<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmailTemplate extends Model
{
    use HasFactory;
    use SoftDeletes;

    /** Set by the database: 1 until deleted, so a deleted row does not block a new one. */
    protected $hidden = ['live'];

    protected $fillable = ['name', 'slug', 'subject', 'shortcodes', 'body'];

    protected $casts = [
        'shortcodes' => 'array',
    ];
}
