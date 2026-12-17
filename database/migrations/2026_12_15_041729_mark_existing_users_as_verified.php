<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Email verification is now required. Accounts that existed before it was
     * turned on were never asked to verify, so treat them as verified rather
     * than lock their owners out.
     */
    public function up(): void
    {
        DB::table('users')
            ->whereNull('email_verified_at')
            ->update(['email_verified_at' => now()]);
    }

    /**
     * Nothing to undo: the accounts this marked cannot be told apart afterwards.
     */
    public function down(): void
    {
        //
    }
};
