<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4F — monthly closing workflow, immutable report snapshots, private export history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monthly_closings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->foreignId('accounting_period_id')->constrained('accounting_periods')->restrictOnDelete();
            $table->string('period_code', 16);
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('status', 32)->default('draft');
            $table->string('scope_type', 16)->default('company');
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->json('readiness_payload')->nullable();
            $table->json('preview_payload')->nullable();
            $table->boolean('has_blocking_issues')->default(false);
            $table->boolean('final_close_blocked')->default(true);
            $table->string('final_close_block_code', 64)->nullable();
            $table->timestamp('prepared_at')->nullable();
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('calculated_at')->nullable();
            $table->foreignId('calculated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('report_snapshot_id')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'accounting_period_id', 'scope_type', 'scope_id'], 'monthly_closings_scope_unique');
            $table->index(['company_id', 'status'], 'monthly_closings_company_status_idx');
            $table->index(['company_id', 'year', 'month'], 'monthly_closings_company_ym_idx');
        });

        Schema::create('monthly_closing_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('monthly_closing_id')->constrained('monthly_closings')->cascadeOnDelete();
            $table->string('check_code', 64);
            $table->string('severity', 16);
            $table->string('status', 16)->default('open');
            $table->string('source_type', 64)->nullable();
            $table->string('source_id', 64)->nullable();
            $table->string('message', 500);
            $table->string('impact', 64)->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['monthly_closing_id', 'severity'], 'monthly_closing_checks_severity_idx');
            $table->index(['company_id', 'check_code'], 'monthly_closing_checks_code_idx');
        });

        Schema::create('financial_report_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->foreignId('monthly_closing_id')->nullable()->constrained('monthly_closings')->nullOnDelete();
            $table->foreignId('accounting_period_id')->nullable()->constrained('accounting_periods')->nullOnDelete();
            $table->string('report_type', 64);
            $table->string('period_code', 16)->nullable();
            $table->date('from_date')->nullable();
            $table->date('to_date')->nullable();
            $table->string('status', 16)->default('draft');
            $table->boolean('is_immutable')->default(false);
            $table->string('input_hash', 64)->nullable();
            $table->json('payload');
            $table->foreignId('supersedes_snapshot_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'report_type', 'period_code'], 'fin_report_snap_type_period_idx');
            $table->index(['company_id', 'status'], 'fin_report_snap_status_idx');
        });

        Schema::table('monthly_closings', function (Blueprint $table) {
            $table->foreign('report_snapshot_id', 'monthly_closings_snapshot_fk')
                ->references('id')
                ->on('financial_report_snapshots')
                ->nullOnDelete();
        });

        Schema::create('report_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('report_type', 64);
            $table->string('format', 8);
            $table->string('status', 16)->default('queued');
            $table->string('locale', 8)->default('en');
            $table->date('from_date')->nullable();
            $table->date('to_date')->nullable();
            $table->string('period_code', 16)->nullable();
            $table->string('scope_type', 16)->nullable();
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->json('filters')->nullable();
            $table->string('disk', 32)->default('local');
            $table->string('storage_path', 500)->nullable();
            $table->string('original_filename', 255)->nullable();
            $table->string('mime_type', 128)->nullable();
            $table->unsignedBigInteger('byte_size')->nullable();
            $table->string('checksum_sha256', 64)->nullable();
            $table->string('idempotency_key', 64)->nullable();
            $table->foreignId('financial_report_snapshot_id')->nullable()
                ->constrained('financial_report_snapshots')->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('downloaded_at')->nullable();
            $table->unsignedInteger('download_count')->default(0);
            $table->text('error_message')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'idempotency_key'], 'report_exports_company_idem_unique');
            $table->index(['company_id', 'status'], 'report_exports_company_status_idx');
            $table->index(['company_id', 'report_type', 'format'], 'report_exports_type_fmt_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_exports');
        Schema::table('monthly_closings', function (Blueprint $table) {
            $table->dropForeign('monthly_closings_snapshot_fk');
        });
        Schema::dropIfExists('financial_report_snapshots');
        Schema::dropIfExists('monthly_closing_checks');
        Schema::dropIfExists('monthly_closings');
    }
};
