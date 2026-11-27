<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4B — receivables, payables, receipts, payments, allocations.
 * Balances derive from these docs + journals; no competing balance ledgers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receivables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->foreignId('party_id')->constrained('parties')->restrictOnDelete();
            $table->foreignId('trip_id')->nullable()->constrained('trips')->nullOnDelete();
            $table->foreignId('trip_load_id')->nullable()->constrained('trip_loads')->restrictOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->decimal('freight_amount', 14, 2)->default(0);
            $table->decimal('recognized_amount', 14, 2)->default(0);
            $table->decimal('allocated_amount', 14, 2)->default(0);
            $table->decimal('outstanding_amount', 14, 2)->default(0);
            $table->date('accounting_date');
            $table->date('due_date')->nullable();
            $table->string('recognition_status', 16)->default('recognized');
            $table->string('source_type', 64);
            $table->string('source_id', 64);
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'source_type', 'source_id'], 'receivables_source_unique');
            $table->unique(['company_id', 'trip_load_id'], 'receivables_company_load_unique');
            $table->index(['company_id', 'party_id', 'accounting_date']);
            $table->index(['company_id', 'recognition_status']);
        });

        Schema::create('payables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->foreignId('fuel_pump_id')->constrained('fuel_pumps')->restrictOnDelete();
            $table->foreignId('diesel_entry_id')->nullable()->constrained('diesel_entries')->nullOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->foreignId('trip_id')->nullable()->constrained('trips')->nullOnDelete();
            $table->string('payable_type', 32);
            $table->string('payment_mode', 16)->default('credit');
            $table->boolean('affects_payable')->default(true);
            $table->decimal('amount', 14, 2)->default(0);
            $table->decimal('allocated_amount', 14, 2)->default(0);
            $table->decimal('outstanding_amount', 14, 2)->default(0);
            $table->date('accounting_date');
            $table->string('status', 16)->default('open');
            $table->string('source_type', 64);
            $table->string('source_id', 64);
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'source_type', 'source_id'], 'payables_source_unique');
            $table->index(['company_id', 'fuel_pump_id', 'accounting_date']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('party_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->uuid('client_uuid')->nullable();
            $table->foreignId('party_id')->constrained('parties')->restrictOnDelete();
            $table->foreignId('payment_account_id')->constrained('payment_accounts')->restrictOnDelete();
            $table->date('receipt_date');
            $table->decimal('amount', 14, 2);
            $table->decimal('allocated_amount', 14, 2)->default(0);
            $table->decimal('unallocated_amount', 14, 2)->default(0);
            $table->string('receipt_kind', 16)->default('settlement');
            $table->string('payment_method', 32)->nullable();
            $table->string('transaction_reference', 128)->nullable();
            $table->string('status', 16)->default('posted');
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('reversed_by_journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->string('reversal_reason', 500)->nullable();
            $table->foreignId('receipt_attachment_id')->nullable()->constrained('attachments')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'client_uuid'], 'party_receipts_client_uuid_unique');
            $table->index(['company_id', 'party_id', 'receipt_date']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('pump_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->uuid('client_uuid')->nullable();
            $table->foreignId('fuel_pump_id')->constrained('fuel_pumps')->restrictOnDelete();
            $table->foreignId('payment_account_id')->constrained('payment_accounts')->restrictOnDelete();
            $table->date('payment_date');
            $table->decimal('amount', 14, 2);
            $table->decimal('allocated_amount', 14, 2)->default(0);
            $table->decimal('unallocated_amount', 14, 2)->default(0);
            $table->string('payment_kind', 16)->default('settlement');
            $table->string('payment_method', 32)->nullable();
            $table->string('transaction_reference', 128)->nullable();
            $table->string('status', 16)->default('posted');
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('reversed_by_journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->string('reversal_reason', 500)->nullable();
            $table->foreignId('receipt_attachment_id')->nullable()->constrained('attachments')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'client_uuid'], 'pump_payments_client_uuid_unique');
            $table->index(['company_id', 'fuel_pump_id', 'payment_date']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('source_type', 32);
            $table->unsignedBigInteger('source_id');
            $table->string('target_type', 32);
            $table->unsignedBigInteger('target_id');
            $table->decimal('amount', 14, 2);
            $table->string('status', 16)->default('active');
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'source_type', 'source_id'], 'payment_allocations_source_idx');
            $table->index(['company_id', 'target_type', 'target_id'], 'payment_allocations_target_idx');
            $table->index(['company_id', 'status']);
        });

        Schema::create('payment_account_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->foreignId('from_payment_account_id')->constrained('payment_accounts')->restrictOnDelete();
            $table->foreignId('to_payment_account_id')->constrained('payment_accounts')->restrictOnDelete();
            $table->date('transfer_date');
            $table->decimal('amount', 14, 2);
            $table->string('status', 16)->default('posted');
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->string('transaction_reference', 128)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'transfer_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_account_transfers');
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('pump_payments');
        Schema::dropIfExists('party_receipts');
        Schema::dropIfExists('payables');
        Schema::dropIfExists('receivables');
    }
};
