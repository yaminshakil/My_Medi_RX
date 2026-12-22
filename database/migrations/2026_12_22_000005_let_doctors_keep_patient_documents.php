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
        // A report added by a doctor belongs to no hospital.
        Schema::table('patient_documents', function (Blueprint $table) {
            $table->foreignId('hospital_id')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('patient_documents', function (Blueprint $table) {
            $table->foreignId('hospital_id')->nullable(false)->change();
        });
    }
};
