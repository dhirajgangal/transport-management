<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4G — Excel import staging (no automatic journal posting).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('status', 32)->default('uploaded');
            $table->string('source_label', 191)->nullable();
            $table->string('idempotency_key', 64)->nullable();
            $table->string('content_sha256', 64)->nullable();
            $table->unsignedInteger('sheet_count')->default(0);
            $table->unsignedInteger('row_count')->default(0);
            $table->unsignedInteger('issue_count')->default(0);
            $table->boolean('financial_posting_blocked')->default(true);
            $table->string('financial_posting_block_code', 64)->nullable();
            $table->json('summary')->nullable();
            $table->timestamp('parsed_at')->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->timestamp('previewed_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('applied_at')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'idempotency_key'], 'import_batches_company_idem_uq');
            $table->index(['company_id', 'status'], 'import_batches_company_status_idx');
            $table->index(['company_id', 'content_sha256'], 'import_batches_sha_idx');
        });

        Schema::create('import_workbooks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('import_batch_id')->constrained('import_batches')->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('original_filename', 255);
            $table->string('safe_filename', 255);
            $table->string('disk', 32)->default('local');
            $table->string('storage_path', 500);
            $table->string('mime_type', 128)->nullable();
            $table->unsignedBigInteger('byte_size')->nullable();
            $table->string('content_sha256', 64);
            $table->json('sheet_names')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'import_batch_id'], 'import_workbooks_batch_idx');
        });

        Schema::create('import_sheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('import_batch_id')->constrained('import_batches')->cascadeOnDelete();
            $table->foreignId('import_workbook_id')->constrained('import_workbooks')->cascadeOnDelete();
            $table->unsignedInteger('sheet_index');
            $table->string('sheet_name', 191);
            $table->string('detected_profile', 64)->nullable();
            $table->unsignedInteger('header_row')->nullable();
            $table->json('headers')->nullable();
            $table->unsignedInteger('row_count')->default(0);
            $table->string('status', 32)->default('parsed');
            $table->timestamps();

            $table->unique(['import_workbook_id', 'sheet_index'], 'import_sheets_wb_idx_uq');
            $table->index(['company_id', 'import_batch_id'], 'import_sheets_batch_idx');
        });

        Schema::create('import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('import_batch_id')->constrained('import_batches')->cascadeOnDelete();
            $table->foreignId('import_sheet_id')->constrained('import_sheets')->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->string('fingerprint', 64);
            $table->string('row_type', 64)->nullable();
            $table->string('status', 32)->default('raw');
            $table->json('raw_values');
            $table->json('normalized_values')->nullable();
            $table->boolean('is_blank')->default(false);
            $table->timestamps();

            $table->unique(['import_sheet_id', 'row_number'], 'import_rows_sheet_row_uq');
            $table->unique(['import_batch_id', 'fingerprint'], 'import_rows_batch_fp_uq');
            $table->index(['company_id', 'import_batch_id', 'status'], 'import_rows_status_idx');
        });

        Schema::create('import_cells', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('import_batch_id')->constrained('import_batches')->cascadeOnDelete();
            $table->foreignId('import_row_id')->constrained('import_rows')->cascadeOnDelete();
            $table->string('column_letter', 8);
            $table->unsignedInteger('column_index');
            $table->string('header_key', 191)->nullable();
            $table->text('raw_value')->nullable();
            $table->text('formula')->nullable();
            $table->text('cached_value')->nullable();
            $table->boolean('formula_cached_mismatch')->default(false);
            $table->boolean('is_blank')->default(false);
            $table->boolean('is_zero')->default(false);
            $table->timestamps();

            $table->unique(['import_row_id', 'column_index'], 'import_cells_row_col_uq');
            $table->index(['company_id', 'import_batch_id'], 'import_cells_batch_idx');
        });

        Schema::create('import_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('import_batch_id')->constrained('import_batches')->cascadeOnDelete();
            $table->string('external_key', 191);
            $table->string('external_display', 255)->nullable();
            $table->string('entity_type', 64);
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('status', 32)->default('unresolved');
            $table->boolean('do_not_merge')->default(false);
            $table->json('meta')->nullable();
            $table->foreignId('mapped_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['import_batch_id', 'entity_type', 'external_key'], 'import_mappings_batch_entity_key_uq');
            $table->index(['company_id', 'entity_type', 'status'], 'import_mappings_entity_status_idx');
        });

        Schema::create('import_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('import_batch_id')->constrained('import_batches')->cascadeOnDelete();
            $table->foreignId('import_sheet_id')->nullable()->constrained('import_sheets')->nullOnDelete();
            $table->foreignId('import_row_id')->nullable()->constrained('import_rows')->nullOnDelete();
            $table->string('severity', 16);
            $table->string('code', 64);
            $table->string('message', 500);
            $table->string('cell_ref', 32)->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['import_batch_id', 'severity'], 'import_issues_severity_idx');
            $table->index(['company_id', 'code'], 'import_issues_code_idx');
        });

        Schema::create('import_posting_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('import_batch_id')->constrained('import_batches')->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('status', 32)->default('draft');
            $table->json('plan_payload');
            $table->boolean('creates_journals')->default(false);
            $table->boolean('journal_posting_blocked')->default(true);
            $table->string('journal_posting_block_code', 64)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('applied_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'import_batch_id', 'status'], 'import_plans_batch_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_posting_plans');
        Schema::dropIfExists('import_issues');
        Schema::dropIfExists('import_mappings');
        Schema::dropIfExists('import_cells');
        Schema::dropIfExists('import_rows');
        Schema::dropIfExists('import_sheets');
        Schema::dropIfExists('import_workbooks');
        Schema::dropIfExists('import_batches');
    }
};
