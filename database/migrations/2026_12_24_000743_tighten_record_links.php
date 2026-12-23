<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** One record per account, not counting deleted ones. */
    private const ONE_PER_ACCOUNT = ['doctors', 'patients', 'pharmacies'];

    /** Rows that may exist once for the same combination. */
    private const PAIRS = [
        'gynae_histories'     => ['prescription_id'],
        'doctor_specialty'    => ['doctor_id', 'medical_specialty_id'],
        'doctor_chamber_user' => ['doctor_chamber_id', 'user_id'],
        'menu_role'           => ['menu_id', 'role_id'],
    ];

    public function up(): void
    {
        $this->stopOnDuplicates();

        foreach (self::ONE_PER_ACCOUNT as $name) {
            if (! Schema::hasColumn($name, 'live')) {
                Schema::table($name, function (Blueprint $table): void {
                    // Empty once deleted, and empty values never clash in a unique index.
                    $table->unsignedTinyInteger('live')->virtualAs('case when deleted_at is null then 1 end');
                });
            }

            Schema::table($name, fn (Blueprint $table) => $table->unique(['user_id', 'live'], "{$name}_account_unique"));
        }

        foreach (self::PAIRS as $name => $columns) {
            Schema::table($name, fn (Blueprint $table) => $table->unique($columns, "{$name}_pair_unique"));
        }

        $known = DB::table('manufacturers')->pluck('id')->map(fn (int $id): string => (string) $id);
        DB::table('vaccines')->whereNotNull('manufacturer_id')->whereNotIn('manufacturer_id', $known)->update(['manufacturer_id' => null]);

        Schema::table('vaccines', fn (Blueprint $table) => $table->unsignedBigInteger('manufacturer_id')->nullable()->change());
        Schema::table('vaccines', fn (Blueprint $table) => $table->foreign('manufacturer_id')->references('id')->on('manufacturers')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('vaccines', fn (Blueprint $table) => $table->dropForeign(['manufacturer_id']));
        Schema::table('vaccines', fn (Blueprint $table) => $table->string('manufacturer_id')->nullable()->change());

        foreach (self::PAIRS as $name => $columns) {
            // The foreign key needs an index of its own before this one goes.
            Schema::table($name, fn (Blueprint $table) => $table->index($columns[0], "{$name}_{$columns[0]}_lookup"));
            Schema::table($name, fn (Blueprint $table) => $table->dropUnique("{$name}_pair_unique"));
        }

        foreach (self::ONE_PER_ACCOUNT as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->index('user_id', "{$name}_user_id_lookup"));
            Schema::table($name, fn (Blueprint $table) => $table->dropUnique("{$name}_account_unique"));

            if ($name !== 'doctors') {
                Schema::table($name, fn (Blueprint $table) => $table->dropColumn('live'));
            }
        }
    }

    /** Checked before anything changes: which of two records to keep is for a person to decide. */
    private function stopOnDuplicates(): void
    {
        $checks = [...array_fill_keys(self::ONE_PER_ACCOUNT, ['user_id']), ...self::PAIRS];

        foreach ($checks as $name => $columns) {
            $duplicates = DB::table($name)
                ->select($columns)
                ->whereNotNull($columns[0])
                ->when(in_array($name, self::ONE_PER_ACCOUNT, true), fn ($query) => $query->whereNull('deleted_at'))
                ->groupBy($columns)
                ->havingRaw('count(*) > 1')
                ->get();

            if ($duplicates->isNotEmpty()) {
                throw new RuntimeException("Table {$name} has duplicate records that must be merged first: {$duplicates->toJson()}");
            }
        }
    }
};
