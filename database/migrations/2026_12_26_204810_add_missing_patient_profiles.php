<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Accounts opened by registering used to get no patient record, so their dashboard,
     * medicines and vaccines answered "not found".
     */
    public function up(): void
    {
        $prefix = 'P-'.now()->format('Ymd').'-';
        $serial = DB::table('patients')->where('patient_number', 'like', "{$prefix}%")->pluck('patient_number')
            ->map(fn (string $number): int => (int) Str::afterLast($number, '-'))
            ->max() ?? 0;

        DB::table('users')
            ->whereNull('deleted_at')
            ->whereIn('id', DB::table('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('roles.name', 'Patient')
                ->where('model_has_roles.model_type', 'App\\Models\\User')
                ->select('model_has_roles.model_id'))
            // A record that was deleted on purpose stays deleted.
            ->whereNotIn('id', DB::table('patients')->whereNotNull('user_id')->select('user_id'))
            ->orderBy('id')
            ->get()
            ->each(function (object $user) use ($prefix, &$serial): void {
                DB::table('patients')->insert([
                    'uuid'           => (string) Str::uuid(),
                    'patient_number' => $prefix.str_pad((string) ++$serial, 4, '0', STR_PAD_LEFT),
                    'user_id'        => $user->id,
                    'name'           => trim("{$user->first_name} {$user->last_name}") ?: ($user->name ?? $user->email),
                    'email'          => $user->email,
                    'phone'          => (string) $user->mobile,
                    'age'            => '',
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ]);
            });
    }

    /** The records may be in use by now, so they stay. */
    public function down(): void {}
};
