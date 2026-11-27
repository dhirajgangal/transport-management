<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4C — partner capital, partner current accounts, vehicle acquisitions.
 * Investment basis ≠ automatic capitalization (ADR-025 / DR-A11).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_capital_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->foreignId('partner_id')->constrained('partners')->restrictOnDelete();
            $table->unsignedBigInteger('vehicle_id')->nullable();
            $table->string('scope_key', 64);
            $table->string('name', 160);
            $table->string('status', 16)->default('active');
            $table->decimal('opening_balance', 14, 2)->default(0);
            $table->date('opening_balance_date')->nullable();
            $table->boolean('opening_posted')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('vehicle_id', 'pca_vehicle_fk')->references('id')->on('vehicles')->nullOnDelete();
            $table->unique(['company_id', 'partner_id', 'scope_key'], 'pca_scope_unique');
            $table->index(['company_id', 'partner_id'], 'pca_partner_idx');
        });

        Schema::create('capital_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->uuid('client_uuid')->nullable();
            $table->unsignedBigInteger('partner_capital_account_id');
            $table->foreignId('partner_id')->constrained('partners')->restrictOnDelete();
            $table->unsignedBigInteger('vehicle_id')->nullable();
            $table->string('transaction_type', 32);
            $table->date('transaction_date');
            $table->decimal('amount', 14, 2);
            $table->unsignedBigInteger('payment_account_id')->nullable();
            $table->string('status', 16)->default('posted');
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->unsignedBigInteger('reversed_by_journal_entry_id')->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('partner_capital_account_id', 'cap_txn_account_fk')
                ->references('id')->on('partner_capital_accounts')->restrictOnDelete();
            $table->foreign('vehicle_id', 'cap_txn_vehicle_fk')->references('id')->on('vehicles')->nullOnDelete();
            $table->foreign('payment_account_id', 'cap_txn_payacct_fk')
                ->references('id')->on('payment_accounts')->nullOnDelete();
            $table->foreign('journal_entry_id', 'cap_txn_je_fk')
                ->references('id')->on('journal_entries')->nullOnDelete();
            $table->foreign('reversed_by_journal_entry_id', 'cap_txn_rev_je_fk')
                ->references('id')->on('journal_entries')->nullOnDelete();
            $table->unique(['company_id', 'client_uuid'], 'cap_txn_client_uuid_unique');
            $table->index(['company_id', 'partner_id', 'transaction_date'], 'cap_txn_partner_date_idx');
            $table->index(['company_id', 'transaction_type'], 'cap_txn_type_idx');
        });

        Schema::create('partner_current_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->foreignId('partner_id')->constrained('partners')->restrictOnDelete();
            $table->string('name', 160);
            $table->string('status', 16)->default('active');
            $table->decimal('opening_balance', 14, 2)->default(0);
            $table->date('opening_balance_date')->nullable();
            $table->boolean('opening_posted')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'partner_id'], 'pcurr_acct_partner_unique');
        });

        Schema::create('partner_current_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->uuid('client_uuid')->nullable();
            $table->unsignedBigInteger('partner_current_account_id');
            $table->foreignId('partner_id')->constrained('partners')->restrictOnDelete();
            $table->string('transaction_type', 32);
            $table->date('transaction_date');
            $table->decimal('amount', 14, 2);
            $table->unsignedBigInteger('payment_account_id')->nullable();
            $table->string('status', 16)->default('posted');
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->unsignedBigInteger('reversed_by_journal_entry_id')->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('partner_current_account_id', 'pcurr_txn_account_fk')
                ->references('id')->on('partner_current_accounts')->restrictOnDelete();
            $table->foreign('payment_account_id', 'pcurr_txn_payacct_fk')
                ->references('id')->on('payment_accounts')->nullOnDelete();
            $table->foreign('journal_entry_id', 'pcurr_txn_je_fk')
                ->references('id')->on('journal_entries')->nullOnDelete();
            $table->foreign('reversed_by_journal_entry_id', 'pcurr_txn_rev_je_fk')
                ->references('id')->on('journal_entries')->nullOnDelete();
            $table->unique(['company_id', 'client_uuid'], 'pcurr_txn_client_uuid_unique');
            $table->index(['company_id', 'partner_id', 'transaction_date'], 'pcurr_txn_partner_date_idx');
        });

        Schema::create('vehicle_acquisitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->foreignId('vehicle_id')->constrained('vehicles')->restrictOnDelete();
            $table->date('acquisition_date');
            $table->decimal('investment_basis_amount', 14, 2);
            $table->decimal('purchase_price_amount', 14, 2)->nullable();
            $table->decimal('other_costs_amount', 14, 2)->nullable();
            $table->string('currency', 3)->default('INR');
            $table->string('capitalization_status', 32)->default('uncapitalized');
            $table->decimal('capitalized_amount', 14, 2)->nullable();
            $table->unsignedBigInteger('capitalization_journal_entry_id')->nullable();
            $table->string('source_reference', 128)->nullable();
            $table->json('component_breakdown')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('capitalization_journal_entry_id', 'veh_acq_cap_je_fk')
                ->references('id')->on('journal_entries')->nullOnDelete();
            $table->unique(['company_id', 'vehicle_id', 'acquisition_date'], 'veh_acq_vehicle_date_unique');
            $table->index(['company_id', 'capitalization_status'], 'veh_acq_cap_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_acquisitions');
        Schema::dropIfExists('partner_current_transactions');
        Schema::dropIfExists('partner_current_accounts');
        Schema::dropIfExists('capital_transactions');
        Schema::dropIfExists('partner_capital_accounts');
    }
};
