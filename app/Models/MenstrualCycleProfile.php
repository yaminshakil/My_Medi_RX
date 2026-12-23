<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MenstrualCycleProfile extends Model
{
    use SoftDeletes;

    /** Set by the database: 1 until deleted, so a deleted row does not block a new one. */
    protected $hidden = ['live'];

    protected $fillable = [
        'user_id',
        'last_period_start',
        'cycle_length',
        'period_length',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'last_period_start' => 'date',
            'cycle_length'      => 'integer',
            'period_length'     => 'integer',
            'is_active'         => 'boolean',
        ];
    }

    /**
     * Administrators see every profile; a doctor only those of people they treat.
     *
     * @param  Builder<MenstrualCycleProfile>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        if (! $viewer->hasRole('Admin')) {
            $query->whereIn('user_id', Patient::query()->treatedBy($viewer->id)->whereNotNull('user_id')->select('user_id'));
        }
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function logs(): HasMany
    {
        return $this->hasMany(MenstrualCycleLog::class);
    }
}
