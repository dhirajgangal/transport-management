<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('disk', 32)->default('local');
            $table->string('path');
            $table->string('original_filename');
            $table->string('mime_type', 127);
            $table->string('extension', 16);
            $table->unsignedBigInteger('size_bytes');
            $table->string('checksum', 64)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'uuid']);
            $table->index(['company_id', 'created_at']);
        });

        Schema::create('vehicle_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('code', 64)->nullable();
            $table->string('description', 500)->nullable();
            $table->string('status', 32)->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'name']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('city', 120)->nullable();
            $table->string('state', 120)->nullable();
            $table->string('pin_code', 12)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('status', 32)->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'name']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->foreignId('branch_id')->nullable()->constrained('company_branches')->nullOnDelete();
            $table->foreignId('vehicle_type_id')->nullable()->constrained('vehicle_types')->nullOnDelete();
            $table->string('registration_number', 32);
            $table->string('registration_number_normalized', 32);
            $table->string('brand', 80)->nullable();
            $table->string('model', 80)->nullable();
            $table->unsignedSmallInteger('manufacturing_year')->nullable();
            $table->string('ownership_type', 16)->default('owned');
            $table->decimal('loading_capacity', 12, 3)->nullable();
            $table->string('capacity_unit', 16)->nullable();
            $table->string('fuel_type', 32)->nullable();
            $table->decimal('opening_odometer', 12, 1)->default(0);
            $table->decimal('current_odometer', 12, 1)->default(0);
            $table->string('rented_owner_name')->nullable();
            $table->string('rented_owner_mobile', 20)->nullable();
            $table->string('rented_owner_address', 500)->nullable();
            $table->foreignId('image_attachment_id')->nullable()->constrained('attachments')->nullOnDelete();
            $table->string('insurance_policy_number', 64)->nullable();
            $table->string('insurance_provider', 120)->nullable();
            $table->date('insurance_expires_on')->nullable();
            $table->string('fitness_certificate_number', 64)->nullable();
            $table->date('fitness_expires_on')->nullable();
            $table->string('permit_number', 64)->nullable();
            $table->date('permit_expires_on')->nullable();
            $table->string('puc_number', 64)->nullable();
            $table->date('puc_expires_on')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 32)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'registration_number_normalized'], 'vehicles_company_reg_unique');
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'ownership_type']);
            $table->index(['company_id', 'vehicle_type_id']);
            $table->index(['company_id', 'branch_id']);
        });

        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('membership_id')->nullable()->constrained('company_memberships')->nullOnDelete();
            $table->string('name');
            $table->string('mobile', 20);
            $table->string('address', 500)->nullable();
            $table->string('licence_number', 64)->nullable();
            $table->string('licence_number_normalized', 64)->nullable();
            $table->string('licence_type', 64)->nullable();
            $table->date('licence_issued_on')->nullable();
            $table->date('licence_expires_on')->nullable();
            $table->date('joined_on')->nullable();
            $table->string('salary_type', 32)->nullable();
            $table->decimal('salary_amount', 14, 2)->nullable();
            $table->string('emergency_contact_name')->nullable();
            $table->string('emergency_contact_mobile', 20)->nullable();
            $table->foreignId('photo_attachment_id')->nullable()->constrained('attachments')->nullOnDelete();
            $table->string('employment_status', 32)->default('active');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'mobile'], 'drivers_company_mobile_unique');
            $table->index(['company_id', 'employment_status']);
            $table->index(['company_id', 'licence_number_normalized']);
            $table->index(['company_id', 'user_id']);
        });

        Schema::create('driver_vehicle_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->foreignId('driver_id')->constrained('drivers')->cascadeOnDelete();
            $table->timestamp('assigned_from');
            $table->timestamp('assigned_to')->nullable();
            $table->boolean('is_primary')->default(true);
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['vehicle_id', 'assigned_to']);
            $table->index(['driver_id', 'assigned_to']);
            $table->index(['company_id', 'vehicle_id']);
        });

        Schema::create('parties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('name');
            $table->string('contact_person')->nullable();
            $table->string('mobile', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('billing_address', 500)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('state', 120)->nullable();
            $table->string('pin_code', 12)->nullable();
            $table->string('gstin', 15)->nullable();
            $table->decimal('credit_limit', 14, 2)->nullable();
            $table->unsignedInteger('payment_terms_days')->nullable();
            $table->decimal('opening_balance', 14, 2)->default(0);
            $table->string('opening_balance_type', 16)->default('receivable');
            $table->date('opening_balance_date')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 32)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'name']);
            $table->index(['company_id', 'mobile']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('fuel_pumps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('name');
            $table->string('contact_person')->nullable();
            $table->string('mobile', 20)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('state', 120)->nullable();
            $table->string('pin_code', 12)->nullable();
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->decimal('current_diesel_rate', 10, 2)->nullable();
            $table->decimal('credit_limit', 14, 2)->nullable();
            $table->decimal('opening_payable_balance', 14, 2)->default(0);
            $table->date('opening_balance_date')->nullable();
            $table->unsignedInteger('payment_terms_days')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 32)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'name']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('fuel_pump_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fuel_pump_id')->constrained('fuel_pumps')->cascadeOnDelete();
            $table->decimal('rate_per_litre', 10, 2);
            $table->timestamp('effective_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->unique(['fuel_pump_id', 'effective_at']);
            $table->index(['fuel_pump_id', 'effective_at']);
            $table->index(['company_id', 'fuel_pump_id']);
        });

        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('name');
            $table->string('mobile', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('address', 500)->nullable();
            $table->date('joined_on')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 32)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'name']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('vehicle_partners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->decimal('share_percent', 5, 2);
            $table->string('share_type', 16)->default('profit');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('status', 32)->default('active');
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['vehicle_id', 'effective_from', 'effective_to']);
            $table->index(['partner_id', 'status']);
            $table->index(['company_id', 'vehicle_id', 'status']);
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('code', 64);
            $table->string('classification', 32);
            $table->boolean('is_system')->default(false);
            $table->string('translation_key', 120)->nullable();
            $table->string('status', 32)->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'classification', 'status']);
        });

        Schema::create('routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->foreignId('origin_location_id')->constrained('locations')->restrictOnDelete();
            $table->foreignId('destination_location_id')->constrained('locations')->restrictOnDelete();
            $table->decimal('estimated_distance_km', 10, 2)->nullable();
            $table->string('status', 32)->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'name']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('unit', 32)->default('ton');
            $table->string('description', 500)->nullable();
            $table->string('status', 32)->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'name']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('vehicle_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->string('document_type', 32);
            $table->string('title')->nullable();
            $table->string('document_number', 64)->nullable();
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->foreignId('attachment_id')->constrained('attachments')->restrictOnDelete();
            $table->foreignId('replaces_document_id')->nullable()->constrained('vehicle_documents')->nullOnDelete();
            $table->boolean('is_current')->default(true);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['vehicle_id', 'document_type', 'is_current'], 'vehicle_docs_current_idx');
            $table->index(['company_id', 'expires_on']);
        });

        Schema::create('driver_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('driver_id')->constrained('drivers')->cascadeOnDelete();
            $table->string('document_type', 32);
            $table->string('title')->nullable();
            $table->string('document_number', 64)->nullable();
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->foreignId('attachment_id')->constrained('attachments')->restrictOnDelete();
            $table->foreignId('replaces_document_id')->nullable()->constrained('driver_documents')->nullOnDelete();
            $table->boolean('is_current')->default(true);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['driver_id', 'document_type', 'is_current'], 'driver_docs_current_idx');
            $table->index(['company_id', 'expires_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_documents');
        Schema::dropIfExists('vehicle_documents');
        Schema::dropIfExists('materials');
        Schema::dropIfExists('routes');
        Schema::dropIfExists('expense_categories');
        Schema::dropIfExists('vehicle_partners');
        Schema::dropIfExists('partners');
        Schema::dropIfExists('fuel_pump_rates');
        Schema::dropIfExists('fuel_pumps');
        Schema::dropIfExists('parties');
        Schema::dropIfExists('driver_vehicle_assignments');
        Schema::dropIfExists('drivers');
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('locations');
        Schema::dropIfExists('vehicle_types');
        Schema::dropIfExists('attachments');
    }
};
