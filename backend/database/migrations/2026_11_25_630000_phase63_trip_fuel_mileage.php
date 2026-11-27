<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6.3 — trip fuel mileage snapshots, vehicle mileage settings, tank evidence.
 * Additive. Does not invent fuel inventory valuation or create expense journals from consumption.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_mileage_settings', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            // Preferred method is optional — never impose unapproved company-wide default.
            $table->string('preferred_method', 32)->nullable();
            // tank_balance | full_tank_to_full_tank | purchased_fuel_estimate | null
            $table->decimal('expected_km_per_litre', 10, 3)->nullable();
            $table->decimal('low_mileage_threshold_km_per_litre', 10, 3)->nullable();
            $table->decimal('tank_capacity_litres', 12, 3)->nullable();
            $table->boolean('warnings_enabled')->default(false);
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->json('meta')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'vehicle_id', 'effective_from'], 'veh_mileage_set_eff_uq');
            $table->index(['company_id', 'vehicle_id'], 'veh_mileage_set_veh_idx');
        });

        Schema::create('trip_fuel_readings', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('trip_id')->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->decimal('opening_tank_litres', 12, 3)->nullable();
            $table->boolean('opening_tank_known')->default(false);
            $table->timestamp('opening_recorded_at')->nullable();
            $table->unsignedBigInteger('opening_photo_attachment_id')->nullable();
            $table->decimal('closing_tank_litres', 12, 3)->nullable();
            $table->boolean('closing_tank_known')->default(false);
            $table->timestamp('closing_recorded_at')->nullable();
            $table->unsignedBigInteger('closing_photo_attachment_id')->nullable();
            $table->string('requested_method', 32)->nullable();
            $table->unsignedBigInteger('opening_full_tank_diesel_entry_id')->nullable();
            $table->unsignedBigInteger('closing_full_tank_diesel_entry_id')->nullable();
            $table->string('client_uuid', 36)->nullable();
            $table->json('meta')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['trip_id'], 'trip_fuel_reading_trip_uq');
            $table->unique(['company_id', 'client_uuid'], 'trip_fuel_reading_client_uq');
            $table->foreign('opening_photo_attachment_id', 'trip_fuel_open_photo_fk')
                ->references('id')->on('attachments')->nullOnDelete();
            $table->foreign('closing_photo_attachment_id', 'trip_fuel_close_photo_fk')
                ->references('id')->on('attachments')->nullOnDelete();
            $table->foreign('opening_full_tank_diesel_entry_id', 'trip_fuel_open_ft_fk')
                ->references('id')->on('diesel_entries')->nullOnDelete();
            $table->foreign('closing_full_tank_diesel_entry_id', 'trip_fuel_close_ft_fk')
                ->references('id')->on('diesel_entries')->nullOnDelete();
        });

        Schema::create('fuel_tank_movements', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('trip_id')->nullable();
            $table->string('movement_type', 32); // transfer_in|transfer_out|drain|other
            $table->decimal('litres', 12, 3);
            $table->timestamp('occurred_at');
            $table->string('notes', 500)->nullable();
            $table->string('client_uuid', 36)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('trip_id', 'fuel_tank_mov_trip_fk')->references('id')->on('trips')->nullOnDelete();
            $table->unique(['company_id', 'client_uuid'], 'fuel_tank_mov_client_uq');
            $table->index(['company_id', 'trip_id'], 'fuel_tank_mov_trip_idx');
        });

        Schema::create('trip_mileage_snapshots', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('trip_id')->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('calculation_version')->default(1);
            $table->string('measurement_method', 32)->nullable();
            $table->string('calculation_status', 32);
            // complete|incomplete|unavailable|estimated|invalid
            $table->boolean('is_estimated')->default(false);
            $table->decimal('odometer_start_km', 14, 1)->nullable();
            $table->decimal('odometer_end_km', 14, 1)->nullable();
            $table->decimal('distance_km', 14, 1)->nullable();
            $table->decimal('gps_observed_distance_km', 14, 3)->nullable();
            $table->decimal('fuel_purchased_litres', 12, 3)->nullable();
            $table->decimal('fuel_purchased_amount', 14, 2)->nullable();
            $table->decimal('fuel_consumed_litres', 12, 3)->nullable();
            $table->boolean('fuel_consumed_known')->default(false);
            $table->decimal('km_per_litre', 10, 3)->nullable();
            $table->decimal('purchased_cost_per_km', 14, 4)->nullable();
            $table->decimal('expected_km_per_litre', 10, 3)->nullable();
            $table->boolean('low_mileage_warning')->default(false);
            $table->json('data_completeness')->nullable();
            $table->json('source_refs')->nullable();
            $table->json('result')->nullable();
            $table->boolean('creates_expense_journal')->default(false); // always false in 6.3
            $table->foreignId('calculated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('calculated_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'vehicle_id', 'calculated_at'], 'trip_mile_snap_veh_idx');
            $table->index(['company_id', 'trip_id', 'calculation_version'], 'trip_mile_snap_trip_ver_idx');
        });

        Schema::create('vehicle_mileage_warnings', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('trip_id')->nullable();
            $table->unsignedBigInteger('trip_mileage_snapshot_id')->nullable();
            $table->string('warning_type', 64)->default('low_mileage');
            $table->decimal('observed_km_per_litre', 10, 3)->nullable();
            $table->decimal('threshold_km_per_litre', 10, 3)->nullable();
            $table->string('status', 32)->default('open'); // open|acknowledged|dismissed
            $table->boolean('from_verified_measurement')->default(false);
            $table->json('evidence')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('trip_id', 'veh_mile_warn_trip_fk')->references('id')->on('trips')->nullOnDelete();
            $table->foreign('trip_mileage_snapshot_id', 'veh_mile_warn_snap_fk')
                ->references('id')->on('trip_mileage_snapshots')->nullOnDelete();
            $table->index(['company_id', 'vehicle_id', 'status'], 'veh_mile_warn_status_idx');
        });

        Schema::table('diesel_entries', function (Blueprint $table) {
            $table->string('fuel_movement_kind', 32)->default('purchase')->after('is_full_tank');
            // purchase|transfer_in|transfer_out|drain — purchases only count toward fuel bought
        });

        if (Schema::hasTable('saas_feature_catalog')) {
            $now = now();
            $features = [
                [
                    'code' => 'mileage.trip',
                    'name' => 'Trip fuel mileage',
                    'module_group' => 'operations',
                    'availability' => 'available',
                    'is_active' => true,
                    'sort_order' => 45,
                    'meta' => json_encode(['phase' => '6.3'], JSON_THROW_ON_ERROR),
                ],
                [
                    'code' => 'fastag.sync.synthetic',
                    'name' => 'FASTag synthetic/test sync (non-production)',
                    'module_group' => 'fastag',
                    'availability' => 'available',
                    'is_active' => true,
                    'sort_order' => 198,
                    'meta' => json_encode([
                        'live_bank_api' => false,
                        'customer_production_live' => false,
                        'note' => 'Not a live bank integration product feature.',
                    ], JSON_THROW_ON_ERROR),
                ],
                [
                    'code' => 'fastag.live_sync',
                    'name' => 'FASTag live bank auto sync',
                    'module_group' => 'fastag',
                    'availability' => 'planned',
                    'is_active' => true,
                    'sort_order' => 197,
                    'meta' => json_encode(['depends_on' => 'B-FASTAG-01'], JSON_THROW_ON_ERROR),
                ],
            ];
            foreach ($features as $row) {
                if (! DB::table('saas_feature_catalog')->where('code', $row['code'])->exists()) {
                    DB::table('saas_feature_catalog')->insert(array_merge($row, [
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]));
                }
            }

            // Correct customer-facing representation: auto_sync is NOT a live bank product.
            DB::table('saas_feature_catalog')->where('code', 'fastag.auto_sync')->update([
                'name' => 'FASTag live auto sync (planned)',
                'availability' => 'planned',
                'meta' => json_encode([
                    'live_bank_api' => true,
                    'customer_production_live' => false,
                    'note' => 'Planned until official bank API access. Use fastag.sync.synthetic for test adapters only.',
                    'superseded_runtime_by' => 'fastag.sync.synthetic',
                ], JSON_THROW_ON_ERROR),
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('diesel_entries', function (Blueprint $table) {
            $table->dropColumn('fuel_movement_kind');
        });
        Schema::dropIfExists('vehicle_mileage_warnings');
        Schema::dropIfExists('trip_mileage_snapshots');
        Schema::dropIfExists('fuel_tank_movements');
        Schema::dropIfExists('trip_fuel_readings');
        Schema::dropIfExists('vehicle_mileage_settings');

        if (Schema::hasTable('saas_feature_catalog')) {
            DB::table('saas_feature_catalog')->whereIn('code', [
                'mileage.trip', 'fastag.sync.synthetic', 'fastag.live_sync',
            ])->delete();
            DB::table('saas_feature_catalog')->where('code', 'fastag.auto_sync')->update([
                'name' => 'FASTag sync (test/synthetic providers)',
                'availability' => 'available',
                'updated_at' => now(),
            ]);
        }
    }
};
