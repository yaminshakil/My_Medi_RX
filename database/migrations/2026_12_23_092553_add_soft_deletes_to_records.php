<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'appointments', 'medicines', 'manufacturers', 'medicine_doses', 'medicine_durations',
        'doctors', 'doctor_educations', 'doctor_experiences', 'doctor_shifts', 'doctor_rosters', 'doctor_availabilities',
        'doctor_verification_documents', 'hospital_verification_documents',
        'pharmacies', 'pharmacy_inventory_items', 'pharmacy_licenses', 'pharmacists', 'pharmacy_suppliers',
        'patient_children', 'menstrual_cycle_profiles', 'pregnancy_profiles', 'pregnancy_symptom_logs',
        'pregnancy_tips', 'pregnancy_weekly_highlights', 'vaccination_schedules', 'medical_specialties',
        'subscription_plans', 'email_templates', 'reviews', 'announcements', 'ai_knowledge_entries', 'ai_symptom_rules',
        'instructions', 'bb_storage_units',
    ];

    /** Columns that must stay unique among rows that are not deleted. */
    private const UNIQUE = [
        'doctors'                     => ['registration_no'],
        'medical_specialties'         => ['name'],
        'subscription_plans'          => ['slug'],
        'email_templates'             => ['slug'],
        'pregnancy_weekly_highlights' => ['week'],
        'menstrual_cycle_profiles'    => ['user_id'],
        'pregnancy_profiles'          => ['user_id'],
        'pregnancy_symptom_logs'      => ['pregnancy_profile_id', 'date'],
        'vaccination_schedules'       => ['vaccine_id', 'schedule_name', 'dose_number'],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->softDeletes()->index());
        }

        foreach (self::UNIQUE as $name => $columns) {
            $old = $this->uniqueIndex($name, $columns);

            Schema::table($name, function (Blueprint $table) use ($name, $columns): void {
                // Empty once deleted, and empty values never clash in a unique index.
                $table->unsignedTinyInteger('live')->virtualAs('case when deleted_at is null then 1 end');
                // The foreign key needs an index of its own before the old one goes.
                $table->index($columns[0], "{$name}_{$columns[0]}_lookup");
            });
            Schema::table($name, fn (Blueprint $table) => $table->unique([...$columns, 'live'], "{$name}_live_unique"));

            if ($old !== null) {
                Schema::table($name, fn (Blueprint $table) => $table->dropUnique($old));
            }
        }
    }

    public function down(): void
    {
        foreach (self::UNIQUE as $name => $columns) {
            Schema::table($name, fn (Blueprint $table) => $table->unique($columns, "{$name}_restored_unique"));
            Schema::table($name, function (Blueprint $table) use ($name, $columns): void {
                $table->dropUnique("{$name}_live_unique");
                $table->dropIndex("{$name}_{$columns[0]}_lookup");
            });
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('live'));
        }

        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropIndex(['deleted_at']));
            Schema::table($name, fn (Blueprint $table) => $table->dropSoftDeletes());
        }
    }

    /** @param  list<string>  $columns */
    private function uniqueIndex(string $table, array $columns): ?string
    {
        return collect(Schema::getIndexes($table))
            ->first(fn (array $index): bool => $index['unique'] && $index['columns'] === $columns)['name'] ?? null;
    }
};
