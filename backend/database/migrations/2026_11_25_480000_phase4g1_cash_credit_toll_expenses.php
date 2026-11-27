<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4G.1 — Cash Credit facilities, online toll payments, daily expense draft/approval.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_credit_facilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('name', 160);
            $table->string('lender_name', 160);
            $table->string('facility_reference', 120)->nullable();
            $table->unsignedBigInteger('vehicle_id')->nullable();
            $table->unsignedBigInteger('vehicle_group_id')->nullable();
            $table->decimal('credit_limit', 14, 2);
            $table->decimal('opening_utilized_balance', 14, 2)->default(0);
            $table->date('opening_balance_date')->nullable();
            $table->boolean('opening_posted')->default(false);
            $table->decimal('outstanding_utilized', 14, 2)->default(0);
            $table->string('status', 32)->default('active');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('vehicle_id', 'cc_fac_vehicle_fk')->references('id')->on('vehicles')->nullOnDelete();
            $table->foreign('vehicle_group_id', 'cc_fac_group_fk')->references('id')->on('vehicle_groups')->nullOnDelete();
            $table->index(['company_id', 'status'], 'cc_fac_status_idx');
        });

        Schema::create('cash_credit_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->uuid('client_uuid')->nullable();
            $table->unsignedBigInteger('cash_credit_facility_id');
            $table->string('transaction_type', 32);
            $table->date('transaction_date');
            $table->decimal('amount', 14, 2);
            $table->unsignedBigInteger('payment_account_id')->nullable();
            $table->string('status', 16)->default('posted');
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('cash_credit_facility_id', 'cc_txn_fac_fk')
                ->references('id')->on('cash_credit_facilities')->restrictOnDelete();
            $table->foreign('payment_account_id', 'cc_txn_pay_fk')
                ->references('id')->on('payment_accounts')->nullOnDelete();
            $table->foreign('journal_entry_id', 'cc_txn_je_fk')
                ->references('id')->on('journal_entries')->nullOnDelete();
            $table->unique(['company_id', 'client_uuid'], 'cc_txn_client_uuid_uq');
            $table->index(['company_id', 'cash_credit_facility_id', 'transaction_date'], 'cc_txn_fac_date_idx');
        });

        Schema::create('online_toll_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->uuid('client_uuid')->nullable();
            $table->unsignedBigInteger('vehicle_id');
            $table->unsignedBigInteger('trip_id')->nullable();
            $table->unsignedBigInteger('trip_expense_id')->nullable();
            $table->unsignedBigInteger('fastag_account_id')->nullable();
            $table->string('payment_mode', 32);
            $table->date('payment_date');
            $table->decimal('amount', 14, 2);
            $table->unsignedBigInteger('payment_account_id')->nullable();
            $table->string('status', 16)->default('posted');
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->string('external_reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('vehicle_id', 'otp_vehicle_fk')->references('id')->on('vehicles')->restrictOnDelete();
            $table->foreign('trip_id', 'otp_trip_fk')->references('id')->on('trips')->nullOnDelete();
            $table->foreign('trip_expense_id', 'otp_texp_fk')->references('id')->on('trip_expenses')->nullOnDelete();
            $table->foreign('fastag_account_id', 'otp_fastag_fk')->references('id')->on('fastag_accounts')->nullOnDelete();
            $table->foreign('payment_account_id', 'otp_pay_fk')->references('id')->on('payment_accounts')->nullOnDelete();
            $table->foreign('journal_entry_id', 'otp_je_fk')->references('id')->on('journal_entries')->nullOnDelete();
            $table->unique(['company_id', 'client_uuid'], 'otp_client_uuid_uq');
            $table->index(['company_id', 'vehicle_id', 'payment_date', 'amount'], 'otp_dup_idx');
        });

        Schema::table('vehicle_fixed_expenses', function (Blueprint $table) {
            $table->date('payment_date')->nullable()->after('expense_date');
            $table->string('entry_source', 32)->default('owner')->after('status');
            $table->foreignId('submitted_by')->nullable()->after('entry_source')->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->after('submitted_by')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
        });

        Schema::table('import_batches', function (Blueprint $table) {
            $table->timestamp('operational_committed_at')->nullable()->after('approved_at');
            $table->foreignId('operational_committed_by')->nullable()->after('operational_committed_at')
                ->constrained('users')->nullOnDelete();
            $table->json('operational_commit_summary')->nullable()->after('operational_committed_by');
        });
    }

    public function down(): void
    {
        Schema::table('import_batches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('operational_committed_by');
            $table->dropColumn(['operational_committed_at', 'operational_commit_summary']);
        });
        Schema::table('vehicle_fixed_expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('submitted_by');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['payment_date', 'entry_source', 'approved_at']);
        });
        Schema::dropIfExists('online_toll_payments');
        Schema::dropIfExists('cash_credit_transactions');
        Schema::dropIfExists('cash_credit_facilities');
    }
};
