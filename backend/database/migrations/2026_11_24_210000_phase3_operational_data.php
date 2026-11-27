<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attachments', function (Blueprint $table) {
            $table->nullableMorphs('attachable');
            $table->string('purpose', 64)->nullable()->after('uploaded_by');
            $table->index(['company_id', 'purpose']);
        });

        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('trip_number', 32);
            $table->string('status', 32)->default('draft');
            $table->foreignId('branch_id')->nullable()->constrained('company_branches')->nullOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->foreignId('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->foreignId('route_id')->nullable()->constrained('routes')->nullOnDelete();
            $table->foreignId('material_id')->nullable()->constrained('materials')->nullOnDelete();
            $table->foreignId('origin_location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('destination_location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->string('vehicle_registration_snapshot', 64)->nullable();
            $table->string('driver_name_snapshot')->nullable();
            $table->string('party_name_snapshot')->nullable();
            $table->string('route_name_snapshot')->nullable();
            $table->string('material_name_snapshot')->nullable();
            $table->string('origin_name_snapshot')->nullable();
            $table->string('destination_name_snapshot')->nullable();
            $table->date('planned_start_date')->nullable();
            $table->date('planned_end_date')->nullable();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 500)->nullable();
            $table->decimal('odometer_start', 12, 1)->nullable();
            $table->decimal('odometer_end', 12, 1)->nullable();
            $table->decimal('freight_amount', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->string('last_correction_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'trip_number'], 'trips_company_number_unique');
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'vehicle_id']);
            $table->index(['company_id', 'driver_id']);
            $table->index(['company_id', 'party_id']);
            $table->index(['company_id', 'planned_start_date']);
        });

        Schema::create('trip_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->string('reason', 500)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['trip_id', 'created_at']);
            $table->index(['company_id', 'trip_id']);
        });

        Schema::create('trip_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('payment_mode', 32)->default('cash');
            $table->date('advance_date');
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'trip_id']);
        });

        Schema::create('diesel_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->foreignId('trip_id')->nullable()->constrained('trips')->nullOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->foreignId('fuel_pump_id')->constrained('fuel_pumps')->restrictOnDelete();
            $table->date('filled_on');
            $table->timestamp('filled_at')->nullable();
            $table->decimal('litres', 12, 3);
            $table->decimal('rate_per_litre', 10, 2);
            $table->decimal('amount', 14, 2);
            $table->boolean('rate_overridden')->default(false);
            $table->string('rate_override_reason', 500)->nullable();
            $table->decimal('odometer_reading', 12, 1);
            $table->boolean('is_full_tank')->default(false);
            $table->string('payment_mode', 32)->default('credit');
            $table->foreignId('receipt_attachment_id')->nullable()->constrained('attachments')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('last_correction_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'vehicle_id', 'filled_on']);
            $table->index(['company_id', 'trip_id']);
            $table->index(['company_id', 'fuel_pump_id']);
            $table->index(['vehicle_id', 'is_full_tank', 'filled_on']);
        });

        Schema::create('trip_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->foreignId('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->foreignId('expense_category_id')->constrained('expense_categories')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('expense_date');
            $table->string('notes', 500)->nullable();
            $table->foreignId('receipt_attachment_id')->nullable()->constrained('attachments')->nullOnDelete();
            $table->string('last_correction_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'trip_id']);
            $table->index(['company_id', 'expense_category_id']);
        });

        Schema::create('vehicle_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->foreignId('expense_category_id')->constrained('expense_categories')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('expense_date');
            $table->string('notes', 500)->nullable();
            $table->foreignId('receipt_attachment_id')->nullable()->constrained('attachments')->nullOnDelete();
            $table->string('last_correction_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'vehicle_id']);
            $table->index(['company_id', 'expense_category_id']);
        });

        Schema::create('vehicle_odometer_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->decimal('reading', 12, 1);
            $table->decimal('previous_reading', 12, 1)->nullable();
            $table->timestamp('recorded_at');
            $table->string('source', 32);
            $table->nullableMorphs('source_ref');
            $table->boolean('is_correction')->default(false);
            $table->string('correction_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['vehicle_id', 'recorded_at']);
            $table->index(['company_id', 'vehicle_id']);
        });

        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('key', 128);
            $table->string('method', 16);
            $table->string('path', 255);
            $table->string('request_hash', 64);
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->json('response_body')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->unique(['company_id', 'user_id', 'key'], 'idempotency_company_user_key_unique');
            $table->index(['expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('vehicle_odometer_logs');
        Schema::dropIfExists('vehicle_expenses');
        Schema::dropIfExists('trip_expenses');
        Schema::dropIfExists('diesel_entries');
        Schema::dropIfExists('trip_advances');
        Schema::dropIfExists('trip_status_histories');
        Schema::dropIfExists('trips');

        Schema::table('attachments', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'purpose']);
            $table->dropMorphs('attachable');
            $table->dropColumn('purpose');
        });
    }
};
