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
            $table->string('signature_path')->nullable();
        });
        Schema::table('prescriptions', function (Blueprint $table) {
            // The signature in use when it was issued, so an old prescription never changes.
            $table->string('signature_path')->nullable();
            $table->string('language', 2)->default('en');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('prescriptions', function (Blueprint $table) {
            $table->dropColumn(['signature_path', 'language']);
        });
        Schema::table('doctors', function (Blueprint $table) {
            $table->dropColumn('signature_path');
        });
    }
};
