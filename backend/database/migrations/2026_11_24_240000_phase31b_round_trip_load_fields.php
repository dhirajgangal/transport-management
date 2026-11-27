<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Confirmed client round-trip rule: each freight movement is a trip_load under one parent trip.
 * Adds per-load origin/destination, loading dates, and empty-travel flag.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trip_loads', function (Blueprint $table) {
            $table->foreignId('origin_location_id')->nullable()->after('sequence')->constrained('locations')->nullOnDelete();
            $table->foreignId('destination_location_id')->nullable()->after('origin_location_id')->constrained('locations')->nullOnDelete();
            $table->string('origin_name_snapshot')->nullable()->after('destination_location_id');
            $table->string('destination_name_snapshot')->nullable()->after('origin_name_snapshot');
            $table->date('loading_date')->nullable()->after('unloading_details');
            $table->date('unloading_date')->nullable()->after('loading_date');
            $table->boolean('is_empty_travel')->default(false)->after('is_legacy_single_load');
        });
    }

    public function down(): void
    {
        Schema::table('trip_loads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('origin_location_id');
            $table->dropConstrainedForeignId('destination_location_id');
            $table->dropColumn([
                'origin_name_snapshot',
                'destination_name_snapshot',
                'loading_date',
                'unloading_date',
                'is_empty_travel',
            ]);
        });
    }
};
