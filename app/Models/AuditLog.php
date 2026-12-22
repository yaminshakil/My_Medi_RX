<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of the central log. Entries are only ever added. */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    public const CATEGORIES = ['admin', 'security', 'prescription', 'error', 'server'];

    public const DAYS_TO_KEEP = 365;

    protected $fillable = [
        'category',
        'level',
        'action',
        'description',
        'user_id',
        'user_name',
        'subject_type',
        'subject_id',
        'details',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return ['details' => 'array', 'created_at' => 'datetime'];
    }
}
