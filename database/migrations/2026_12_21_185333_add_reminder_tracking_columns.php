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
        Schema::table('medication_logs', function (Blueprint $table) {
            $table->dateTime('reminded_at')->nullable();
            $table->index(['status', 'scheduled_at']);
        });

        Schema::table('patient_medications', function (Blueprint $table) {
            $table->dateTime('refill_reminded_at')->nullable();
        });

        Schema::table('vaccination_records', function (Blueprint $table) {
            $table->dateTime('reminded_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('medication_logs', function (Blueprint $table) {
            $table->dropIndex(['status', 'scheduled_at']);
            $table->dropColumn('reminded_at');
        });

        Schema::table('patient_medications', function (Blueprint $table) {
            $table->dropColumn('refill_reminded_at');
        });

        Schema::table('vaccination_records', function (Blueprint $table) {
            $table->dropColumn('reminded_at');
        });
    }
};
