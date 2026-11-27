<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4A — Chart of accounts, journals, periods, payment accounts, source postings.
 * Posted journals are never cascade-deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('code', 64);
            $table->string('name');
            $table->string('name_hi')->nullable();
            $table->string('name_gu')->nullable();
            $table->string('classification', 16);
            $table->string('normal_balance', 8);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_postable')->default(true);
            $table->boolean('is_active')->default(true);
            $table->foreignId('parent_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'code'], 'accounts_company_code_unique');
            $table->index(['company_id', 'classification']);
            $table->index(['company_id', 'is_active']);
        });

        Schema::create('accounting_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('code', 16);
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 16)->default('open');
            $table->timestamp('locked_at')->nullable();
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'accounting_periods_company_code_unique');
            $table->unique(['company_id', 'year', 'month'], 'accounting_periods_company_year_month_unique');
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'starts_on', 'ends_on']);
        });

        Schema::create('payment_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('name');
            $table->string('account_type', 16);
            $table->foreignId('gl_account_id')->constrained('accounts')->restrictOnDelete();
            $table->char('currency', 3)->default('INR');
            $table->string('status', 16)->default('active');
            $table->string('bank_name')->nullable();
            $table->string('masked_account_number', 32)->nullable();
            $table->string('ifsc_masked', 32)->nullable();
            $table->boolean('is_default')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'name'], 'payment_accounts_company_name_unique');
            $table->index(['company_id', 'status']);
        });

        Schema::create('financial_source_postings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('source_type', 64);
            $table->string('source_id', 64);
            $table->string('purpose', 64);
            $table->string('operation_key', 128)->nullable();
            $table->foreignId('journal_entry_id')->nullable();
            $table->string('status', 16)->default('posted');
            $table->string('payload_hash', 64)->nullable();
            $table->timestamps();

            $table->unique(
                ['company_id', 'source_type', 'source_id', 'purpose'],
                'financial_source_postings_unique'
            );
            $table->index(['company_id', 'journal_entry_id']);
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('journal_number', 32);
            $table->date('accounting_date');
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('accounting_period_id')->nullable()->constrained('accounting_periods')->restrictOnDelete();
            $table->string('source_type', 64);
            $table->string('source_id', 64);
            $table->string('purpose', 64)->default('post');
            $table->string('description', 500)->nullable();
            $table->string('status', 16)->default('posted');
            $table->foreignId('reverses_journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('reversed_by_journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->string('reversal_reason', 500)->nullable();
            $table->char('currency', 3)->default('INR');
            $table->decimal('total_debit', 14, 2)->default(0);
            $table->decimal('total_credit', 14, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'journal_number'], 'journal_entries_company_number_unique');
            $table->index(['company_id', 'accounting_date']);
            $table->index(['company_id', 'source_type', 'source_id']);
            $table->index(['company_id', 'status']);
        });

        Schema::table('financial_source_postings', function (Blueprint $table) {
            $table->foreign('journal_entry_id')
                ->references('id')
                ->on('journal_entries')
                ->restrictOnDelete();
        });

        Schema::create('journal_entry_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('journal_entry_id')->constrained('journal_entries')->restrictOnDelete();
            $table->unsignedInteger('line_no');
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->decimal('debit', 14, 2)->default(0);
            $table->decimal('credit', 14, 2)->default(0);
            $table->char('currency', 3)->default('INR');
            $table->string('description', 500)->nullable();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->foreignId('vehicle_group_id')->nullable()->constrained('vehicle_groups')->nullOnDelete();
            $table->foreignId('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->foreignId('fuel_pump_id')->nullable()->constrained('fuel_pumps')->nullOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $table->foreignId('trip_id')->nullable()->constrained('trips')->nullOnDelete();
            $table->foreignId('trip_load_id')->nullable()->constrained('trip_loads')->nullOnDelete();
            $table->foreignId('payment_account_id')->nullable()->constrained('payment_accounts')->nullOnDelete();
            $table->timestamps();

            $table->unique(['journal_entry_id', 'line_no'], 'journal_entry_lines_entry_line_unique');
            $table->index(['company_id', 'account_id']);
            $table->index(['company_id', 'party_id']);
            $table->index(['company_id', 'fuel_pump_id']);
            $table->index(['company_id', 'driver_id']);
            $table->index(['company_id', 'trip_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_entry_lines');
        Schema::table('financial_source_postings', function (Blueprint $table) {
            $table->dropForeign(['journal_entry_id']);
        });
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('financial_source_postings');
        Schema::dropIfExists('payment_accounts');
        Schema::dropIfExists('accounting_periods');
        Schema::dropIfExists('accounts');
    }
};
