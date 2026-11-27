<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drivers', function (Blueprint $table) {
            $table->string('compensation_type', 32)->nullable()->after('salary_amount');
        });

        Schema::table('expense_categories', function (Blueprint $table) {
            $table->string('entry_mode', 32)->default('amount_only')->after('classification');
            $table->boolean('requires_description')->default(false)->after('entry_mode');
            $table->boolean('requires_custom_name')->default(false)->after('requires_description');
            $table->boolean('is_compensation_related')->default(false)->after('requires_custom_name');
        });

        Schema::table('trip_loads', function (Blueprint $table) {
            $table->decimal('estimated_weight', 14, 3)->nullable()->after('quantity');
            $table->string('estimated_weight_unit', 32)->nullable()->after('estimated_weight');
            // false = freight missing (API null); true + 0.00 = explicit zero (ADR-033).
            $table->boolean('freight_amount_is_set')->default(true)->after('freight_amount');
        });

        Schema::table('trip_expenses', function (Blueprint $table) {
            $table->string('expense_name', 160)->nullable()->after('amount');
            $table->string('expense_description', 500)->nullable()->after('expense_name');
        });

        Schema::create('driver_compensation_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('drivers')->cascadeOnDelete();
            $table->string('compensation_type', 32);
            $table->decimal('daily_allowance_amount', 14, 2)->nullable();
            $table->decimal('daily_wage_amount', 14, 2)->nullable();
            // Nullable: no business max-day cap (ADR-037 / B-DRV-01). Legacy column retained for optional hints/history.
            $table->unsignedSmallInteger('max_selectable_days')->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('status', 16)->default('active');
            $table->boolean('is_company_default')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'compensation_type', 'effective_from'], 'driver_comp_rates_company_type_from_idx');
            $table->index(['company_id', 'driver_id', 'effective_from'], 'driver_comp_rates_driver_from_idx');
        });

        Schema::create('driver_compensation_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->uuid('client_uuid')->nullable();
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->foreignId('driver_id')->constrained('drivers')->cascadeOnDelete();
            $table->string('compensation_type_snapshot', 32);
            $table->unsignedSmallInteger('days');
            $table->decimal('rate_snapshot', 14, 2);
            $table->decimal('amount', 14, 2);
            $table->unsignedSmallInteger('configured_max_days_snapshot')->nullable();
            $table->foreignId('rate_id')->nullable()->constrained('driver_compensation_rates')->nullOnDelete();
            $table->date('entry_date');
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'client_uuid'], 'driver_comp_entries_company_client_uuid_unique');
            $table->index(['company_id', 'trip_id']);
            $table->index(['company_id', 'driver_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_compensation_entries');
        Schema::dropIfExists('driver_compensation_rates');

        Schema::table('trip_expenses', function (Blueprint $table) {
            $table->dropColumn(['expense_name', 'expense_description']);
        });

        Schema::table('trip_loads', function (Blueprint $table) {
            $table->dropColumn(['estimated_weight', 'estimated_weight_unit', 'freight_amount_is_set']);
        });

        Schema::table('expense_categories', function (Blueprint $table) {
            $table->dropColumn([
                'entry_mode',
                'requires_description',
                'requires_custom_name',
                'is_compensation_related',
            ]);
        });

        Schema::table('drivers', function (Blueprint $table) {
            $table->dropColumn('compensation_type');
        });
    }
};
