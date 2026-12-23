<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pharmacy_inventory_items', function (Blueprint $table): void {
            $table->unsignedInteger('discount_min_quantity')->default(1)->after('discount_percentage');
            $table->date('discount_starts_on')->nullable()->after('discount_min_quantity');
            $table->date('discount_ends_on')->nullable()->after('discount_starts_on');
        });
        Schema::table('pharmacy_licenses', function (Blueprint $table): void {
            $table->timestamp('expiry_warned_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pharmacy_inventory_items', function (Blueprint $table): void {
            $table->dropColumn(['discount_min_quantity', 'discount_starts_on', 'discount_ends_on']);
        });
        Schema::table('pharmacy_licenses', function (Blueprint $table): void {
            $table->dropColumn('expiry_warned_at');
        });
    }
};
