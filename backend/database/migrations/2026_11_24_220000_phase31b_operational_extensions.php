<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->boolean('legacy_freight_mode')->default(true)->after('freight_amount');
            $table->decimal('contribution_amount', 14, 2)->nullable()->after('legacy_freight_mode');
            $table->date('accounting_date')->nullable()->after('contribution_amount');
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->string('partner_type', 32)->default('individual')->after('name');
        });

        Schema::table('trip_advances', function (Blueprint $table) {
            $table->foreignId('driver_id')->nullable()->after('trip_id')->constrained('drivers')->nullOnDelete();
            $table->string('advance_kind', 32)->default('initial')->after('driver_id');
        });

        Schema::create('trip_loads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->unsignedInteger('sequence');
            $table->foreignId('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->foreignId('material_id')->nullable()->constrained('materials')->nullOnDelete();
            $table->string('party_name_snapshot')->nullable();
            $table->string('material_name_snapshot')->nullable();
            $table->decimal('quantity', 14, 3)->nullable();
            $table->string('unit', 32)->nullable();
            $table->string('freight_basis', 32)->default('fixed');
            $table->decimal('rate', 14, 4)->nullable();
            $table->decimal('distance_km', 12, 1)->nullable();
            $table->decimal('freight_amount', 14, 2)->default(0);
            $table->string('payment_status', 32)->default('pending');
            $table->string('payment_method', 32)->nullable();
            $table->text('loading_details')->nullable();
            $table->text('unloading_details')->nullable();
            $table->boolean('is_legacy_single_load')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'trip_id', 'sequence'], 'trip_loads_company_trip_seq_unique');
            $table->index(['company_id', 'trip_id']);
            $table->index(['company_id', 'party_id']);
        });

        Schema::create('trip_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->foreignId('trip_load_id')->nullable()->constrained('trip_loads')->nullOnDelete();
            $table->unsignedInteger('sequence');
            $table->string('stop_type', 16);
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->string('location_name_snapshot')->nullable();
            $table->string('address', 500)->nullable();
            $table->timestamp('planned_at')->nullable();
            $table->timestamp('arrived_at')->nullable();
            $table->timestamp('departed_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'trip_id', 'sequence'], 'trip_stops_company_trip_seq_unique');
            $table->index(['company_id', 'trip_id']);
        });

        Schema::table('diesel_entries', function (Blueprint $table) {
            $table->foreignId('trip_load_id')->nullable()->after('trip_id')->constrained('trip_loads')->nullOnDelete();
            $table->string('allocation_scope', 16)->default('trip')->after('trip_load_id');
        });

        Schema::table('trip_expenses', function (Blueprint $table) {
            $table->foreignId('trip_load_id')->nullable()->after('trip_id')->constrained('trip_loads')->nullOnDelete();
            $table->string('allocation_scope', 16)->default('trip')->after('trip_load_id');
        });

        Schema::create('vehicle_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('name');
            $table->string('code', 64)->nullable();
            $table->string('status', 16)->default('active');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'name'], 'vehicle_groups_company_name_unique');
            $table->index(['company_id', 'status']);
        });

        Schema::create('vehicle_group_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_group_id')->constrained('vehicle_groups')->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('status', 16)->default('active');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'vehicle_group_id']);
            $table->index(['company_id', 'vehicle_id']);
            $table->index(['vehicle_group_id', 'effective_from', 'effective_to'], 'vehicle_group_members_effective_idx');
        });

        Schema::create('entity_identity_maps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('entity_type', 32);
            $table->unsignedBigInteger('canonical_entity_id')->nullable();
            $table->string('external_key', 191);
            $table->string('external_display', 255)->nullable();
            $table->string('source', 64)->default('manual');
            $table->string('status', 32)->default('unresolved');
            $table->boolean('do_not_merge')->default(false);
            $table->json('meta')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'entity_type', 'external_key'], 'entity_identity_maps_unique_key');
            $table->index(['company_id', 'entity_type', 'status']);
        });

        Schema::create('driver_advance_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->decimal('total_advance_amount', 14, 2)->default(0);
            $table->decimal('total_actual_expense_amount', 14, 2)->default(0);
            $table->decimal('utilized_amount', 14, 2)->default(0);
            $table->decimal('returned_amount', 14, 2)->default(0);
            $table->decimal('reimbursement_payable_amount', 14, 2)->default(0);
            $table->decimal('outstanding_amount', 14, 2)->default(0);
            $table->string('status', 32)->default('open');
            $table->boolean('missing_settlement_evidence')->default(false);
            $table->decimal('workbook_result_amount', 14, 2)->nullable();
            $table->decimal('imported_advance_amount', 14, 2)->nullable();
            $table->decimal('verified_expense_amount', 14, 2)->nullable();
            $table->decimal('reconciled_accounting_result', 14, 2)->nullable();
            $table->decimal('unresolved_difference_amount', 14, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'trip_id'], 'driver_advance_settlements_company_trip_unique');
            $table->index(['company_id', 'driver_id']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('driver_advance_settlement_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('settlement_id')->constrained('driver_advance_settlements')->cascadeOnDelete();
            $table->string('event_type', 32);
            $table->decimal('amount', 14, 2);
            $table->string('payment_mode', 32)->nullable();
            $table->date('event_date');
            $table->foreignId('trip_advance_id')->nullable()->constrained('trip_advances')->nullOnDelete();
            $table->foreignId('trip_expense_id')->nullable()->constrained('trip_expenses')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['company_id', 'settlement_id']);
        });

        // Seed explicit do-not-merge identity guidance for the approved 4680 pair (company-agnostic template rows are not inserted;
        // companies create maps at import time). Placeholder comment retained for ADR-030.
        DB::statement('SELECT 1');
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_advance_settlement_events');
        Schema::dropIfExists('driver_advance_settlements');
        Schema::dropIfExists('entity_identity_maps');
        Schema::dropIfExists('vehicle_group_members');
        Schema::dropIfExists('vehicle_groups');

        Schema::table('trip_expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('trip_load_id');
            $table->dropColumn('allocation_scope');
        });

        Schema::table('diesel_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('trip_load_id');
            $table->dropColumn('allocation_scope');
        });

        Schema::dropIfExists('trip_stops');
        Schema::dropIfExists('trip_loads');

        Schema::table('trip_advances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('driver_id');
            $table->dropColumn('advance_kind');
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->dropColumn('partner_type');
        });

        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn(['legacy_freight_mode', 'contribution_amount', 'accounting_date']);
        });
    }
};
