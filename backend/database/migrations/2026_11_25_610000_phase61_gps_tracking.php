<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6.1 — GPS tracking sessions, consents, points, latest locations.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Promote gps.tracking from planned → available now that backend exists.
        if (Schema::hasTable('saas_feature_catalog')) {
            DB::table('saas_feature_catalog')
                ->where('code', 'gps.tracking')
                ->update(['availability' => 'available', 'updated_at' => now()]);
        }

        Schema::create('gps_tracking_consents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->unsignedBigInteger('sync_device_id')->nullable();
            $table->string('policy_version', 64);
            $table->string('status', 32)->default('granted'); // granted|withdrawn
            $table->timestamp('granted_at');
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('withdrawal_reason', 255)->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->foreign('sync_device_id', 'gps_consent_device_fk')
                ->references('id')->on('sync_devices')->nullOnDelete();
            $table->index(['company_id', 'user_id', 'status'], 'gps_consent_user_status_idx');
        });

        Schema::create('gps_tracking_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('driver_id')->constrained('drivers')->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->restrictOnDelete();
            $table->foreignId('trip_id')->nullable()->constrained('trips')->nullOnDelete();
            $table->unsignedBigInteger('sync_device_id')->nullable();
            $table->unsignedBigInteger('consent_id')->nullable();
            $table->string('source', 32)->default('driver_smartphone');
            $table->string('status', 32)->default('active'); // active|paused|stopped
            $table->string('work_context', 32)->default('active_trip'); // active_trip|authorized_work
            $table->timestamp('started_at');
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->string('stop_reason', 64)->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->foreign('sync_device_id', 'gps_session_device_fk')
                ->references('id')->on('sync_devices')->nullOnDelete();
            $table->foreign('consent_id', 'gps_session_consent_fk')
                ->references('id')->on('gps_tracking_consents')->nullOnDelete();
            $table->index(['company_id', 'vehicle_id', 'status'], 'gps_session_vehicle_status_idx');
            $table->index(['company_id', 'driver_id', 'status'], 'gps_session_driver_status_idx');
            $table->index(['company_id', 'trip_id'], 'gps_session_trip_idx');
        });

        Schema::create('gps_location_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('client_location_uuid');
            $table->foreignId('session_id')->constrained('gps_tracking_sessions')->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->restrictOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->foreignId('trip_id')->nullable()->constrained('trips')->nullOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('horizontal_accuracy_m', 10, 2)->nullable();
            $table->decimal('speed_mps', 10, 3)->nullable();
            $table->decimal('heading_deg', 6, 2)->nullable();
            $table->decimal('altitude_m', 10, 2)->nullable();
            $table->timestamp('recorded_at'); // device clock
            $table->timestamp('received_at'); // server clock
            $table->string('source', 32)->default('driver_smartphone');
            $table->string('payload_hash', 64);
            $table->string('ingest_status', 32)->default('accepted'); // accepted|duplicate|rejected|conflict
            $table->string('reject_code', 64)->nullable();
            $table->boolean('is_latest_candidate')->default(true);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'client_location_uuid'], 'gps_point_client_uq');
            $table->index(['company_id', 'vehicle_id', 'recorded_at'], 'gps_point_vehicle_time_idx');
            $table->index(['company_id', 'trip_id', 'recorded_at'], 'gps_point_trip_time_idx');
            $table->index(['company_id', 'session_id', 'id'], 'gps_point_session_idx');
        });

        Schema::create('gps_vehicle_latest_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->restrictOnDelete();
            $table->unsignedBigInteger('session_id')->nullable();
            $table->unsignedBigInteger('point_id')->nullable();
            $table->foreignId('trip_id')->nullable()->constrained('trips')->nullOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('horizontal_accuracy_m', 10, 2)->nullable();
            $table->decimal('speed_mps', 10, 3)->nullable();
            $table->decimal('heading_deg', 6, 2)->nullable();
            $table->decimal('altitude_m', 10, 2)->nullable();
            $table->timestamp('recorded_at');
            $table->timestamp('received_at');
            $table->string('source', 32)->default('driver_smartphone');
            $table->string('tracking_status', 32)->default('unknown');
            $table->timestamps();

            $table->unique(['company_id', 'vehicle_id'], 'gps_latest_vehicle_uq');
            $table->foreign('session_id', 'gps_latest_session_fk')
                ->references('id')->on('gps_tracking_sessions')->nullOnDelete();
            $table->foreign('point_id', 'gps_latest_point_fk')
                ->references('id')->on('gps_location_points')->nullOnDelete();
        });

        Schema::create('gps_tracking_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('session_id')->nullable();
            $table->string('event_type', 64);
            $table->json('payload')->nullable();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign('session_id', 'gps_evt_session_fk')
                ->references('id')->on('gps_tracking_sessions')->nullOnDelete();
            $table->index(['company_id', 'session_id', 'id'], 'gps_evt_session_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gps_tracking_events');
        Schema::dropIfExists('gps_vehicle_latest_locations');
        Schema::dropIfExists('gps_location_points');
        Schema::dropIfExists('gps_tracking_sessions');
        Schema::dropIfExists('gps_tracking_consents');

        if (Schema::hasTable('saas_feature_catalog')) {
            DB::table('saas_feature_catalog')
                ->where('code', 'gps.tracking')
                ->update(['availability' => 'planned', 'updated_at' => now()]);
        }
    }
};
