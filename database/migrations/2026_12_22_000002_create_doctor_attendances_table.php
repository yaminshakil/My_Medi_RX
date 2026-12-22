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
        Schema::table('hospitals', function (Blueprint $table) {
            $table->unsignedSmallInteger('attendance_radius')->default(200);
        });
        Schema::create('doctor_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('hospital_id')->constrained()->cascadeOnDelete();
            $table->dateTime('checked_in_at');
            $table->unsignedSmallInteger('check_in_distance');
            $table->unsignedSmallInteger('check_in_accuracy');
            $table->dateTime('checked_out_at')->nullable();
            $table->unsignedSmallInteger('check_out_distance')->nullable();
            $table->unsignedSmallInteger('check_out_accuracy')->nullable();
            $table->timestamps();

            $table->index(['hospital_id', 'checked_in_at']);
            $table->index(['doctor_id', 'checked_in_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('doctor_attendances');
        Schema::table('hospitals', function (Blueprint $table) {
            $table->dropColumn('attendance_radius');
        });
    }
};
