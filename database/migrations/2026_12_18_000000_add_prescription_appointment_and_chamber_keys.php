<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The prescriptions table is created before appointments and doctor_chambers,
 * so its foreign keys to them are added here. Databases created before this
 * change may already have them, so each key is only added when missing.
 */
return new class extends Migration
{
    /**
     * @var array<string, string>
     */
    private array $keys = [
        'appointment_id' => 'appointments',
        'chamber_id'     => 'doctor_chambers',
    ];

    public function up(): void
    {
        foreach ($this->keys as $column => $table) {
            if ($this->hasForeignKey($column)) {
                continue;
            }

            Schema::table('prescriptions', function (Blueprint $blueprint) use ($column, $table): void {
                $blueprint->foreign($column)->references('id')->on($table)->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (array_keys($this->keys) as $column) {
            if (! $this->hasForeignKey($column)) {
                continue;
            }

            Schema::table('prescriptions', function (Blueprint $blueprint) use ($column): void {
                $blueprint->dropForeign([$column]);
            });
        }
    }

    private function hasForeignKey(string $column): bool
    {
        foreach (Schema::getForeignKeys('prescriptions') as $foreignKey) {
            if ($foreignKey['columns'] === [$column]) {
                return true;
            }
        }

        return false;
    }
};
