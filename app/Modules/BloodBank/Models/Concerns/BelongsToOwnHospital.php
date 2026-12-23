<?php

namespace App\Modules\BloodBank\Models\Concerns;

use App\Models\HospitalStaff;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * A hospital account only ever sees blood bank records of its own hospital:
 * lists, totals, links and lookups alike. Administrators see every hospital.
 * Scheduled jobs (nobody signed in) and patients are not limited here.
 */
trait BelongsToOwnHospital
{
    protected static function bootBelongsToOwnHospital(): void
    {
        static::addGlobalScope('own-hospital', function (Builder $query): void {
            $user = Auth::user();

            if (! $user instanceof User || $user->hasRole('Admin')) {
                return;
            }

            if ($user->hasAnyRole(['Hospital', ...HospitalStaff::JOBS]) || $user->workplace() !== null) {
                static::limitToHospital($query, (int) $user->workplace()?->id);
            }
        });
    }

    /**
     * @param  Builder<static>  $query
     */
    protected static function limitToHospital(Builder $query, int $hospitalId): void
    {
        $query->where($query->qualifyColumn('hospital_id'), $hospitalId);
    }
}
