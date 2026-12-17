<?php

namespace App\Listeners;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Auth\Events\Verified;

/**
 * Gives a newly verified account the patient records that carry its email.
 *
 * This waits for verification so that nobody can claim someone else's
 * records just by registering with their email address. Records already
 * linked to an account are left alone.
 */
class LinkPatientRecordsOnVerification
{
    public function handle(Verified $event): void
    {
        $user = $event->user;

        if (! $user instanceof User || blank($user->email)) {
            return;
        }

        Patient::query()
            ->where('email', $user->email)
            ->whereNull('user_id')
            ->update(['user_id' => $user->id]);
    }
}
