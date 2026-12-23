<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Prescriptions outlive the accounts and medicine lists they were made with.
     */
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->softDeletes());

        Schema::table('prescriptions', function (Blueprint $table): void {
            $table->string('doctor_registration_no')->nullable()->after('signature_path');
            $table->string('doctor_qualification')->nullable()->after('doctor_registration_no');
        });

        DB::table('doctors')->select(['id', 'user_id', 'registration_no', 'qualification'])->orderBy('id')->each(
            fn (object $doctor) => DB::table('prescriptions')->where('doctor_id', $doctor->user_id)->update([
                'doctor_registration_no' => $doctor->registration_no,
                'doctor_qualification'   => mb_substr((string) $doctor->qualification, 0, 255) ?: null,
            ])
        );

        $this->relink('patients', 'user_id', 'users', 'set null');
        $this->relink('prescriptions', 'patient_id', 'patients', 'restrict');
        $this->relink('prescription_medicines', 'medicine_id', 'medicines', 'restrict');
    }

    public function down(): void
    {
        $this->relink('prescription_medicines', 'medicine_id', 'medicines', 'cascade');
        $this->relink('prescriptions', 'patient_id', 'patients', 'cascade');
        $this->relink('patients', 'user_id', 'users', 'cascade');

        Schema::table('prescriptions', fn (Blueprint $table) => $table->dropColumn(['doctor_registration_no', 'doctor_qualification']));
        Schema::table('users', fn (Blueprint $table) => $table->dropSoftDeletes());
    }

    private function relink(string $table, string $column, string $parent, string $onDelete): void
    {
        Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropForeign([$column]));
        Schema::table($table, fn (Blueprint $blueprint) => $blueprint->foreign($column)->references('id')->on($parent)->onDelete($onDelete));
    }
};
