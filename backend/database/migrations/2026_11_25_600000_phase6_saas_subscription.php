<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6 — SaaS plans, feature catalog, subscriptions, invoices, payments.
 * Platform billing is separate from tenant transport journals.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saas_feature_catalog', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 160);
            $table->string('description', 500)->nullable();
            $table->string('module_group', 64)->nullable();
            // planned | implemented | available
            $table->string('availability', 32)->default('planned');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('saas_plans', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('code', 64)->unique();
            $table->string('name', 160);
            $table->string('description', 1000)->nullable();
            // active | archived
            $table->string('status', 32)->default('active');
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('saas_plan_versions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('saas_plan_id')->constrained('saas_plans')->restrictOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('currency', 3)->default('INR');
            $table->decimal('price_monthly', 14, 2)->nullable();
            $table->decimal('price_yearly', 14, 2)->nullable();
            $table->boolean('trial_enabled')->default(false);
            $table->unsignedInteger('trial_days')->nullable();
            $table->unsignedInteger('limit_vehicles')->nullable();
            $table->unsignedInteger('limit_drivers')->nullable();
            $table->unsignedInteger('limit_users')->nullable();
            $table->unsignedBigInteger('limit_storage_bytes')->nullable();
            $table->json('feature_codes')->nullable(); // list of saas_feature_catalog.code
            $table->json('entitlement_snapshot')->nullable(); // frozen copy for contracts
            $table->timestamp('effective_from');
            $table->timestamp('effective_to')->nullable();
            $table->boolean('is_current')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['saas_plan_id', 'version_number'], 'saas_plan_ver_uq');
            $table->index(['saas_plan_id', 'is_current'], 'saas_plan_ver_current_idx');
        });

        Schema::create('saas_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('saas_plan_id')->constrained('saas_plans')->restrictOnDelete();
            $table->foreignId('saas_plan_version_id')->constrained('saas_plan_versions')->restrictOnDelete();
            // Lifecycle: trial_active|trial_expired|pending_payment|active|past_due|expired|cancelled|suspended
            $table->string('status', 32);
            $table->string('billing_interval', 16)->nullable(); // monthly|yearly
            $table->string('currency', 3)->default('INR');
            $table->decimal('price_snapshot', 14, 2)->nullable();
            $table->json('entitlement_snapshot')->nullable();
            $table->json('limits_snapshot')->nullable();
            $table->timestamp('trial_started_at')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->boolean('trial_consumed')->default(false);
            $table->string('cancel_reason', 255)->nullable();
            $table->json('meta')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'status'], 'saas_sub_company_status_idx');
            $table->unique(['company_id', 'uuid'], 'saas_sub_company_uuid_uq');
        });

        // At most one "open" subscription per company (trial_active/pending_payment/active/past_due/suspended)
        // Enforced in service layer with lockForUpdate; status index above supports lookups.

        Schema::create('saas_subscription_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('saas_subscription_id')->constrained('saas_subscriptions')->cascadeOnDelete();
            $table->string('event_type', 64);
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32)->nullable();
            $table->json('payload')->nullable();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['company_id', 'saas_subscription_id', 'id'], 'saas_sub_evt_idx');
        });

        Schema::create('saas_plan_change_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('saas_subscription_id')->constrained('saas_subscriptions')->cascadeOnDelete();
            $table->foreignId('from_plan_version_id')->constrained('saas_plan_versions')->restrictOnDelete();
            $table->foreignId('to_plan_version_id')->constrained('saas_plan_versions')->restrictOnDelete();
            $table->string('change_type', 32); // upgrade|downgrade|interval_change
            $table->string('status', 32)->default('pending'); // pending|approved|rejected|applied|cancelled
            $table->string('billing_interval', 16)->nullable();
            $table->json('notes')->nullable();
            // proration_policy_blocked until commercial decision
            $table->boolean('proration_blocked')->default(true);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('saas_invoices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('saas_subscription_id')->nullable()->constrained('saas_subscriptions')->nullOnDelete();
            $table->string('invoice_number', 64);
            $table->string('currency', 3)->default('INR');
            $table->decimal('subtotal', 14, 2);
            $table->decimal('tax_total', 14, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->string('status', 32)->default('draft'); // draft|issued|paid|void|failed
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->json('price_snapshot')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'invoice_number'], 'saas_inv_number_uq');
            $table->index(['company_id', 'status'], 'saas_inv_status_idx');
        });

        Schema::create('saas_invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('saas_invoice_id')->constrained('saas_invoices')->cascadeOnDelete();
            $table->string('description', 255);
            $table->decimal('quantity', 14, 2)->default(1);
            $table->decimal('unit_amount', 14, 2);
            $table->decimal('line_total', 14, 2);
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('saas_payment_attempts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('saas_subscription_id')->nullable()->constrained('saas_subscriptions')->nullOnDelete();
            $table->foreignId('saas_invoice_id')->nullable()->constrained('saas_invoices')->nullOnDelete();
            $table->string('provider', 64)->default('test');
            $table->string('provider_reference', 128)->nullable();
            $table->string('currency', 3)->default('INR');
            $table->decimal('amount', 14, 2);
            $table->string('status', 32)->default('pending'); // pending|verified|failed|rejected
            $table->string('failure_code', 64)->nullable();
            $table->json('request_payload')->nullable();
            $table->json('verified_payload')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status'], 'saas_pay_status_idx');
            $table->unique(['provider', 'provider_reference'], 'saas_pay_provider_ref_uq');
        });

        Schema::create('saas_payment_provider_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 64);
            $table->string('event_id', 128);
            $table->string('event_type', 64)->nullable();
            $table->string('signature_status', 32)->default('pending'); // verified|rejected
            $table->json('payload');
            $table->foreignId('saas_payment_attempt_id')->nullable()->constrained('saas_payment_attempts')->nullOnDelete();
            $table->string('processing_status', 32)->default('received'); // received|processed|ignored|failed
            $table->string('error_code', 64)->nullable();
            $table->timestamps();

            $table->unique(['provider', 'event_id'], 'saas_provider_evt_uq');
        });

        Schema::create('saas_usage_locks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('resource', 32); // vehicles|drivers|users|storage
            $table->timestamps();
            $table->unique(['company_id', 'resource'], 'saas_usage_lock_uq');
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('subscription_enforcement')->default(false)->after('status');
            $table->timestamp('subscription_onboarded_at')->nullable()->after('subscription_enforcement');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['subscription_enforcement', 'subscription_onboarded_at']);
        });
        Schema::dropIfExists('saas_usage_locks');
        Schema::dropIfExists('saas_payment_provider_events');
        Schema::dropIfExists('saas_payment_attempts');
        Schema::dropIfExists('saas_invoice_lines');
        Schema::dropIfExists('saas_invoices');
        Schema::dropIfExists('saas_plan_change_requests');
        Schema::dropIfExists('saas_subscription_events');
        Schema::dropIfExists('saas_subscriptions');
        Schema::dropIfExists('saas_plan_versions');
        Schema::dropIfExists('saas_plans');
        Schema::dropIfExists('saas_feature_catalog');
    }
};
