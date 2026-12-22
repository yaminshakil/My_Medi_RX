<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pharmacies', function (Blueprint $table): void {
            $table->unsignedSmallInteger('expiry_alert_days')->default(30)->after('logo');
        });

        Schema::table('pharmacy_inventory_items', function (Blueprint $table): void {
            $table->string('dosage_form', 50)->nullable()->after('strength');
            $table->string('manufacturer')->nullable()->after('dosage_form');
            $table->timestamp('low_stock_alerted_at')->nullable();
        });

        Schema::create('pharmacy_suppliers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pharmacy_id')->constrained()->cascadeOnDelete();
            $table->string('company_name');
            $table->string('agent_name')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['pharmacy_id', 'company_name']);
        });

        Schema::create('pharmacy_stock_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pharmacy_inventory_item_id')->constrained()->cascadeOnDelete();
            $table->string('batch_number', 100)->nullable();
            $table->date('expiry_date')->nullable();
            $table->unsignedInteger('quantity')->default(0);
            $table->timestamp('expiry_alerted_at')->nullable();
            $table->timestamps();
            $table->index(['pharmacy_inventory_item_id', 'expiry_date'], 'pharm_batches_item_expiry_idx');
        });

        Schema::create('pharmacy_stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pharmacy_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pharmacy_inventory_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pharmacy_stock_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('pharmacy_supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('pharmacy_prescription_order_id')->nullable()
                ->constrained(indexName: 'pharm_movements_order_fk')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30);
            $table->integer('quantity');
            $table->unsignedInteger('balance_after');
            $table->string('invoice_number', 100)->nullable();
            $table->decimal('unit_cost', 10, 2)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->index(['pharmacy_id', 'created_at']);
            $table->index(['pharmacy_inventory_item_id', 'created_at'], 'pharm_movements_item_created_idx');
        });

        Schema::table('pharmacy_prescription_orders', function (Blueprint $table): void {
            $table->timestamp('processing_at')->nullable()->after('received_at');
            $table->timestamp('cancelled_at')->nullable()->after('dispensed_at');
            $table->string('cancelled_by', 20)->nullable()->after('cancelled_at');
            $table->string('cancel_reason', 500)->nullable()->after('cancelled_by');
            // A cancelled prescription can go to another pharmacy, so one prescription may have several orders.
            $table->index('prescription_id', 'pharm_rx_orders_prescription_idx');
        });
        Schema::table('pharmacy_prescription_orders', function (Blueprint $table): void {
            $table->dropUnique(['prescription_id']);
        });

        $this->startBatches();
    }

    public function down(): void
    {
        Schema::table('pharmacy_prescription_orders', function (Blueprint $table): void {
            $table->unique('prescription_id');
        });
        Schema::table('pharmacy_prescription_orders', function (Blueprint $table): void {
            $table->dropIndex('pharm_rx_orders_prescription_idx');
            $table->dropColumn(['processing_at', 'cancelled_at', 'cancelled_by', 'cancel_reason']);
        });
        Schema::dropIfExists('pharmacy_stock_movements');
        Schema::dropIfExists('pharmacy_stock_batches');
        Schema::dropIfExists('pharmacy_suppliers');
        Schema::table('pharmacy_inventory_items', function (Blueprint $table): void {
            $table->dropColumn(['dosage_form', 'manufacturer', 'low_stock_alerted_at']);
        });
        Schema::table('pharmacies', function (Blueprint $table): void {
            $table->dropColumn('expiry_alert_days');
        });
    }

    /** Stock entered before batches existed becomes one batch without a number. */
    private function startBatches(): void
    {
        DB::table('pharmacy_inventory_items')->where('stock_quantity', '>', 0)->orderBy('id')->each(function (object $item): void {
            $batchId = DB::table('pharmacy_stock_batches')->insertGetId([
                'pharmacy_inventory_item_id' => $item->id,
                'expiry_date'                => $item->expiry_date,
                'quantity'                   => $item->stock_quantity,
                'created_at'                 => now(),
                'updated_at'                 => now(),
            ]);
            DB::table('pharmacy_stock_movements')->insert([
                'pharmacy_id'                => $item->pharmacy_id,
                'pharmacy_inventory_item_id' => $item->id,
                'pharmacy_stock_batch_id'    => $batchId,
                'type'                       => 'opening',
                'quantity'                   => $item->stock_quantity,
                'balance_after'              => $item->stock_quantity,
                'created_at'                 => now(),
                'updated_at'                 => now(),
            ]);
        });
    }
};
