<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Extends Phase 3 operational tables with offline client UUIDs and
 * trip detail fields required by the Phase 3 execution prompt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->uuid('client_uuid')->nullable()->after('uuid');
            $table->decimal('material_quantity', 12, 3)->nullable()->after('material_name_snapshot');
            $table->string('material_unit', 32)->nullable()->after('material_quantity');
            $table->decimal('actual_distance', 12, 1)->nullable()->after('odometer_end');
            $table->string('payment_method', 32)->nullable()->after('freight_amount');
            $table->text('loading_details')->nullable()->after('payment_method');
            $table->text('unloading_details')->nullable()->after('loading_details');

            $table->unique(['company_id', 'client_uuid'], 'trips_company_client_uuid_unique');
        });

        Schema::table('diesel_entries', function (Blueprint $table) {
            $table->uuid('client_uuid')->nullable()->after('uuid');
            $table->unique(['company_id', 'client_uuid'], 'diesel_entries_company_client_uuid_unique');
        });

        Schema::table('trip_expenses', function (Blueprint $table) {
            $table->uuid('client_uuid')->nullable()->after('uuid');
            $table->unique(['company_id', 'client_uuid'], 'trip_expenses_company_client_uuid_unique');
        });

        Schema::table('vehicle_expenses', function (Blueprint $table) {
            $table->uuid('client_uuid')->nullable()->after('uuid');
            $table->unique(['company_id', 'client_uuid'], 'vehicle_expenses_company_client_uuid_unique');
        });
    }

    public function down(): void
    {
        Schema::table('vehicle_expenses', function (Blueprint $table) {
            $table->dropUnique('vehicle_expenses_company_client_uuid_unique');
            $table->dropColumn('client_uuid');
        });

        Schema::table('trip_expenses', function (Blueprint $table) {
            $table->dropUnique('trip_expenses_company_client_uuid_unique');
            $table->dropColumn('client_uuid');
        });

        Schema::table('diesel_entries', function (Blueprint $table) {
            $table->dropUnique('diesel_entries_company_client_uuid_unique');
            $table->dropColumn('client_uuid');
        });

        Schema::table('trips', function (Blueprint $table) {
            $table->dropUnique('trips_company_client_uuid_unique');
            $table->dropColumn([
                'client_uuid',
                'material_quantity',
                'material_unit',
                'actual_distance',
                'payment_method',
                'loading_details',
                'unloading_details',
            ]);
        });
    }
};
