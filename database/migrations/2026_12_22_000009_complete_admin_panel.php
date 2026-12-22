<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('suspended_until')->nullable();
            $table->string('suspension_reason', 500)->nullable();
        });

        Schema::table('doctors', function (Blueprint $table): void {
            $table->string('verification_status', 20)->default('pending')->index();
            $table->string('verification_note', 1000)->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
        });

        // Doctors who already work here keep their access; an administrator can still withdraw it.
        DB::table('doctors')->update(['verification_status' => 'approved']);

        Schema::create('doctor_verification_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('doctor_id')->constrained()->cascadeOnDelete();
            $table->string('document_type', 40);
            $table->string('original_name');
            $table->string('path');
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('category', 20);
            $table->string('level', 10)->default('info');
            $table->string('action', 120);
            $table->string('description', 500);
            // Kept without a foreign key: the record must outlive the account.
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('user_name')->nullable();
            $table->string('subject_type', 60)->nullable();
            $table->string('subject_id', 60)->nullable();
            $table->json('details')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->nullable()->index();
            $table->index(['category', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('announcements', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 150);
            $table->string('title_bn', 150)->nullable();
            $table->text('body');
            $table->text('body_bn')->nullable();
            $table->string('level', 20)->default('info');
            $table->string('audience', 20)->default('all');
            $table->string('link', 255)->nullable();
            $table->boolean('show_banner')->default(true);
            $table->boolean('send_notification')->default(true);
            $table->boolean('is_draft')->default(false);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->unsignedInteger('notified_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['is_draft', 'starts_at']);
        });

        Schema::create('prescription_flags', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('prescription_id')->constrained()->cascadeOnDelete();
            $table->string('rule', 40);
            $table->string('severity', 10);
            $table->string('reason', 500);
            $table->string('status', 20)->default('open')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 1000)->nullable();
            $table->timestamps();
            $table->unique(['prescription_id', 'rule']);
        });

        Schema::create('prescription_scans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('prescription_id')->constrained()->cascadeOnDelete();
            $table->string('source', 20);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable()->index();
        });

        Schema::create('ai_knowledge_entries', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 150);
            $table->string('category', 60)->nullable();
            $table->json('keywords');
            $table->text('content');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('ai_symptom_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->json('symptoms');
            $table->unsignedTinyInteger('min_matches')->default(1);
            $table->string('urgency', 20);
            $table->text('advice');
            $table->text('advice_bn')->nullable();
            $table->string('specialty', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['ai_symptom_rules', 'ai_knowledge_entries', 'prescription_scans', 'prescription_flags', 'announcements', 'audit_logs', 'doctor_verification_documents'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('doctors', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('verified_by');
            $table->dropIndex(['verification_status']);
            $table->dropColumn(['verification_status', 'verification_note', 'verified_at']);
        });

        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['suspended_until', 'suspension_reason']));
    }
};
