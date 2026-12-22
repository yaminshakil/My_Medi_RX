<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('doctors', function (Blueprint $table) {
            // Set while a hospital looks after a profile whose doctor has not signed in yet.
            $table->foreignId('registered_by_hospital_id')->nullable()->constrained('hospitals')->nullOnDelete();
        });

        Schema::table('doctor_chambers', function (Blueprint $table) {
            // The doctor has left; the chamber stays for past visits and prescriptions.
            $table->timestamp('ended_at')->nullable();
        });

        Schema::table('bb_physicians', function (Blueprint $table) {
            $table->foreignId('hospital_id')->nullable()->constrained('hospitals')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // Two hospitals can list the same doctor.
            $table->dropUnique(['license_no']);
            $table->unique(['hospital_id', 'license_no']);
            $table->unique(['hospital_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bb_physicians', function (Blueprint $table) {
            $table->dropForeign(['hospital_id']);
            $table->dropForeign(['user_id']);
            $table->dropUnique(['hospital_id', 'license_no']);
            $table->dropUnique(['hospital_id', 'user_id']);
            $table->dropColumn(['hospital_id', 'user_id']);
            $table->unique('license_no');
        });

        Schema::table('doctor_chambers', function (Blueprint $table) {
            $table->dropColumn('ended_at');
        });

        Schema::table('doctors', function (Blueprint $table) {
            $table->dropConstrainedForeignId('registered_by_hospital_id');
        });
    }
};
