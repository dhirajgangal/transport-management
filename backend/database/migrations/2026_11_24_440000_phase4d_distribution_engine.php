<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4D — configurable distribution schemes, versions, stages, runs.
 * Calculation/snapshots only; journal posting remains blocked (DR-A01/A09/A16/A17/A18).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('distribution_schemes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('name', 160);
            $table->string('description', 500)->nullable();
            $table->string('target_type', 32);
            $table->unsignedBigInteger('vehicle_id')->nullable();
            $table->unsignedBigInteger('vehicle_group_id')->nullable();
            $table->string('status', 16)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('vehicle_id', 'dist_sch_vehicle_fk')->references('id')->on('vehicles')->nullOnDelete();
            $table->foreign('vehicle_group_id', 'dist_sch_vgroup_fk')->references('id')->on('vehicle_groups')->nullOnDelete();
            $table->index(['company_id', 'target_type', 'status'], 'dist_sch_target_status_idx');
            $table->index(['company_id', 'vehicle_id'], 'dist_sch_vehicle_idx');
            $table->index(['company_id', 'vehicle_group_id'], 'dist_sch_vgroup_idx');
        });

        Schema::create('distribution_scheme_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('distribution_scheme_id');
            $table->unsignedInteger('version_number');
            $table->string('status', 16)->default('draft');
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('superseded_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('distribution_scheme_id', 'dist_ver_scheme_fk')
                ->references('id')->on('distribution_schemes')->restrictOnDelete();
            $table->unique(['distribution_scheme_id', 'version_number'], 'dist_ver_scheme_num_uq');
            $table->index(['company_id', 'status', 'effective_from'], 'dist_ver_active_idx');
        });

        Schema::create('distribution_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('distribution_scheme_version_id');
            $table->unsignedInteger('sort_order');
            $table->string('name', 120);
            $table->string('stage_key', 64);
            $table->string('calculation_basis', 32);
            $table->string('allocation_method', 32);
            $table->string('line_type', 32)->default('allocation');
            $table->timestamps();

            $table->foreign('distribution_scheme_version_id', 'dist_stg_ver_fk')
                ->references('id')->on('distribution_scheme_versions')->cascadeOnDelete();
            $table->unique(['distribution_scheme_version_id', 'sort_order'], 'dist_stg_order_uq');
            $table->unique(['distribution_scheme_version_id', 'stage_key'], 'dist_stg_key_uq');
        });

        Schema::create('distribution_stage_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('distribution_stage_id');
            $table->foreignId('partner_id')->constrained('partners')->restrictOnDelete();
            $table->unsignedInteger('sort_order');
            $table->decimal('percentage', 9, 6)->nullable();
            $table->timestamps();

            $table->foreign('distribution_stage_id', 'dist_mem_stg_fk')
                ->references('id')->on('distribution_stages')->cascadeOnDelete();
            $table->unique(['distribution_stage_id', 'partner_id'], 'dist_mem_partner_uq');
            $table->unique(['distribution_stage_id', 'sort_order'], 'dist_mem_order_uq');
        });

        Schema::create('distribution_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->uuid('client_uuid')->nullable();
            $table->unsignedBigInteger('distribution_scheme_id');
            $table->unsignedBigInteger('distribution_scheme_version_id');
            $table->string('target_type', 32);
            $table->unsignedBigInteger('vehicle_id')->nullable();
            $table->unsignedBigInteger('vehicle_group_id')->nullable();
            $table->unsignedBigInteger('accounting_period_id')->nullable();
            $table->string('period_label', 64)->nullable();
            $table->date('result_date')->nullable();
            $table->decimal('input_distributable_amount', 14, 2);
            $table->decimal('allocated_total_amount', 14, 2)->default(0);
            $table->decimal('rounding_adjustment_amount', 14, 2)->default(0);
            $table->string('status', 32)->default('preview');
            $table->string('posting_status', 32)->default('not_posted');
            $table->json('scheme_snapshot');
            $table->json('readiness')->nullable();
            $table->json('beneficiary_totals')->nullable();
            $table->timestamp('calculated_at')->nullable();
            $table->timestamp('snapshot_locked_at')->nullable();
            $table->foreignId('snapshot_locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->string('posting_block_reason', 500)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('distribution_scheme_id', 'dist_run_scheme_fk')
                ->references('id')->on('distribution_schemes')->restrictOnDelete();
            $table->foreign('distribution_scheme_version_id', 'dist_run_ver_fk')
                ->references('id')->on('distribution_scheme_versions')->restrictOnDelete();
            $table->foreign('vehicle_id', 'dist_run_vehicle_fk')->references('id')->on('vehicles')->nullOnDelete();
            $table->foreign('vehicle_group_id', 'dist_run_vgroup_fk')->references('id')->on('vehicle_groups')->nullOnDelete();
            $table->foreign('accounting_period_id', 'dist_run_period_fk')
                ->references('id')->on('accounting_periods')->nullOnDelete();
            $table->foreign('journal_entry_id', 'dist_run_je_fk')
                ->references('id')->on('journal_entries')->nullOnDelete();
            $table->unique(['company_id', 'client_uuid'], 'dist_run_client_uuid_uq');
            $table->index(['company_id', 'status'], 'dist_run_status_idx');
            $table->index(['company_id', 'vehicle_id', 'result_date'], 'dist_run_vehicle_date_idx');
        });

        Schema::create('distribution_run_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('distribution_run_id');
            $table->unsignedInteger('stage_sort_order');
            $table->string('stage_key', 64);
            $table->string('stage_name', 120);
            $table->string('line_type', 32);
            $table->string('calculation_basis', 32);
            $table->decimal('basis_amount', 14, 2);
            $table->foreignId('partner_id')->constrained('partners')->restrictOnDelete();
            $table->unsignedInteger('member_sort_order');
            $table->decimal('percentage', 9, 6)->nullable();
            $table->decimal('amount', 14, 2);
            $table->boolean('is_rounding_adjustment')->default(false);
            $table->timestamps();

            $table->foreign('distribution_run_id', 'dist_item_run_fk')
                ->references('id')->on('distribution_runs')->cascadeOnDelete();
            $table->index(['distribution_run_id', 'partner_id'], 'dist_item_partner_idx');
            $table->index(['distribution_run_id', 'stage_sort_order'], 'dist_item_stage_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('distribution_run_items');
        Schema::dropIfExists('distribution_runs');
        Schema::dropIfExists('distribution_stage_members');
        Schema::dropIfExists('distribution_stages');
        Schema::dropIfExists('distribution_scheme_versions');
        Schema::dropIfExists('distribution_schemes');
    }
};
