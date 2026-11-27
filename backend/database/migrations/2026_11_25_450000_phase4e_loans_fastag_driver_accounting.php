<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4E — vehicle loans/EMI, FASTag, driver salary/compensation posting, advance journals.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('vehicle_id');
            $table->string('lender_name', 160);
            $table->string('loan_reference', 120)->nullable();
            $table->date('start_date');
            $table->date('maturity_date')->nullable();
            $table->decimal('original_principal', 14, 2);
            $table->decimal('opening_outstanding_principal', 14, 2);
            $table->decimal('outstanding_principal', 14, 2);
            $table->decimal('interest_rate_percent', 9, 6)->nullable();
            $table->decimal('emi_amount', 14, 2)->nullable();
            $table->string('installment_frequency', 32)->nullable();
            $table->unsignedInteger('total_installments')->nullable();
            $table->string('status', 32)->default('active');
            $table->boolean('terms_complete')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('vehicle_id', 'vloans_vehicle_fk')->references('id')->on('vehicles')->restrictOnDelete();
            $table->index(['company_id', 'vehicle_id'], 'vloans_vehicle_idx');
            $table->index(['company_id', 'status'], 'vloans_status_idx');
        });

        Schema::create('loan_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('vehicle_loan_id');
            $table->unsignedInteger('sequence_number');
            $table->date('due_date')->nullable();
            $table->decimal('scheduled_amount', 14, 2)->nullable();
            $table->decimal('scheduled_principal', 14, 2)->nullable();
            $table->decimal('scheduled_interest', 14, 2)->nullable();
            $table->decimal('paid_amount', 14, 2)->default(0);
            $table->string('status', 32)->default('open');
            $table->timestamps();

            $table->foreign('vehicle_loan_id', 'loan_inst_loan_fk')
                ->references('id')->on('vehicle_loans')->cascadeOnDelete();
            $table->unique(['vehicle_loan_id', 'sequence_number'], 'loan_inst_seq_uq');
        });

        Schema::create('loan_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->uuid('client_uuid')->nullable();
            $table->unsignedBigInteger('vehicle_loan_id');
            $table->unsignedBigInteger('loan_installment_id')->nullable();
            $table->date('payment_date');
            $table->decimal('amount', 14, 2);
            $table->decimal('principal_amount', 14, 2)->nullable();
            $table->decimal('interest_amount', 14, 2)->nullable();
            $table->decimal('fee_amount', 14, 2)->nullable();
            $table->string('breakdown_status', 32)->default('complete');
            $table->string('funding_source', 32)->default('company');
            $table->unsignedBigInteger('partner_id')->nullable();
            $table->string('partner_funding_classification', 32)->nullable();
            $table->unsignedBigInteger('payment_account_id')->nullable();
            $table->string('payment_reference', 120)->nullable();
            $table->string('status', 16)->default('posted');
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->unsignedBigInteger('reversed_by_journal_entry_id')->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('vehicle_loan_id', 'loan_pay_loan_fk')
                ->references('id')->on('vehicle_loans')->restrictOnDelete();
            $table->foreign('loan_installment_id', 'loan_pay_inst_fk')
                ->references('id')->on('loan_installments')->nullOnDelete();
            $table->foreign('partner_id', 'loan_pay_partner_fk')->references('id')->on('partners')->nullOnDelete();
            $table->foreign('payment_account_id', 'loan_pay_payacct_fk')
                ->references('id')->on('payment_accounts')->nullOnDelete();
            $table->foreign('journal_entry_id', 'loan_pay_je_fk')
                ->references('id')->on('journal_entries')->nullOnDelete();
            $table->foreign('reversed_by_journal_entry_id', 'loan_pay_rev_je_fk')
                ->references('id')->on('journal_entries')->nullOnDelete();
            $table->unique(['company_id', 'client_uuid'], 'loan_pay_client_uuid_uq');
            $table->index(['company_id', 'vehicle_loan_id', 'payment_date'], 'loan_pay_loan_date_idx');
        });

        Schema::create('fastag_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('vehicle_id')->nullable();
            $table->string('provider_name', 120);
            $table->string('masked_tag_id', 64)->nullable();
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

            $table->foreign('vehicle_id', 'fastag_acct_vehicle_fk')->references('id')->on('vehicles')->nullOnDelete();
            $table->index(['company_id', 'vehicle_id'], 'fastag_acct_vehicle_idx');
        });

        Schema::create('fastag_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->uuid('client_uuid')->nullable();
            $table->unsignedBigInteger('fastag_account_id');
            $table->string('transaction_type', 32);
            $table->date('transaction_date');
            $table->decimal('amount', 14, 2);
            $table->unsignedBigInteger('payment_account_id')->nullable();
            $table->unsignedBigInteger('trip_id')->nullable();
            $table->unsignedBigInteger('trip_expense_id')->nullable();
            $table->string('status', 16)->default('posted');
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->unsignedBigInteger('reversed_by_journal_entry_id')->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('fastag_account_id', 'fastag_txn_acct_fk')
                ->references('id')->on('fastag_accounts')->restrictOnDelete();
            $table->foreign('payment_account_id', 'fastag_txn_payacct_fk')
                ->references('id')->on('payment_accounts')->nullOnDelete();
            $table->foreign('trip_id', 'fastag_txn_trip_fk')->references('id')->on('trips')->nullOnDelete();
            $table->foreign('trip_expense_id', 'fastag_txn_texp_fk')
                ->references('id')->on('trip_expenses')->nullOnDelete();
            $table->foreign('journal_entry_id', 'fastag_txn_je_fk')
                ->references('id')->on('journal_entries')->nullOnDelete();
            $table->foreign('reversed_by_journal_entry_id', 'fastag_txn_rev_je_fk')
                ->references('id')->on('journal_entries')->nullOnDelete();
            $table->unique(['company_id', 'client_uuid'], 'fastag_txn_client_uuid_uq');
            $table->index(['company_id', 'fastag_account_id', 'transaction_date'], 'fastag_txn_acct_date_idx');
        });

        Schema::create('driver_salary_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->foreignId('driver_id')->constrained('drivers')->restrictOnDelete();
            $table->string('compensation_type', 32);
            $table->decimal('monthly_salary_amount', 14, 2)->nullable();
            $table->decimal('daily_allowance_amount', 14, 2)->nullable();
            $table->decimal('daily_wage_amount', 14, 2)->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('status', 16)->default('active');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'driver_id', 'effective_from'], 'drv_sal_hist_driver_idx');
        });

        Schema::create('driver_salary_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->uuid('client_uuid')->nullable();
            $table->foreignId('driver_id')->constrained('drivers')->restrictOnDelete();
            $table->unsignedBigInteger('salary_history_id')->nullable();
            $table->string('period_label', 32);
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('gross_amount', 14, 2);
            $table->decimal('adjustment_amount', 14, 2)->default(0);
            $table->decimal('payable_amount', 14, 2);
            $table->decimal('paid_amount', 14, 2)->default(0);
            $table->decimal('outstanding_amount', 14, 2);
            $table->string('status', 32)->default('draft');
            $table->unsignedBigInteger('accrual_journal_entry_id')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('salary_history_id', 'drv_sal_rec_hist_fk')
                ->references('id')->on('driver_salary_history')->nullOnDelete();
            $table->foreign('accrual_journal_entry_id', 'drv_sal_rec_accrual_je_fk')
                ->references('id')->on('journal_entries')->nullOnDelete();
            $table->unique(['company_id', 'client_uuid'], 'drv_sal_rec_client_uuid_uq');
            $table->unique(['company_id', 'driver_id', 'period_label'], 'drv_sal_rec_period_uq');
        });

        Schema::create('driver_salary_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->uuid('client_uuid')->nullable();
            $table->unsignedBigInteger('driver_salary_record_id');
            $table->date('payment_date');
            $table->decimal('amount', 14, 2);
            $table->unsignedBigInteger('payment_account_id');
            $table->string('status', 16)->default('posted');
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->unsignedBigInteger('reversed_by_journal_entry_id')->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('driver_salary_record_id', 'drv_sal_pay_rec_fk')
                ->references('id')->on('driver_salary_records')->restrictOnDelete();
            $table->foreign('payment_account_id', 'drv_sal_pay_payacct_fk')
                ->references('id')->on('payment_accounts')->restrictOnDelete();
            $table->foreign('journal_entry_id', 'drv_sal_pay_je_fk')
                ->references('id')->on('journal_entries')->nullOnDelete();
            $table->foreign('reversed_by_journal_entry_id', 'drv_sal_pay_rev_je_fk')
                ->references('id')->on('journal_entries')->nullOnDelete();
            $table->unique(['company_id', 'client_uuid'], 'drv_sal_pay_client_uuid_uq');
        });

        Schema::create('vehicle_fixed_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique();
            $table->uuid('client_uuid')->nullable();
            $table->unsignedBigInteger('vehicle_id');
            $table->unsignedBigInteger('expense_category_id')->nullable();
            $table->string('expense_code', 64);
            $table->date('expense_date');
            $table->decimal('amount', 14, 2);
            $table->string('classification', 32)->default('operating_expense');
            $table->unsignedBigInteger('payment_account_id')->nullable();
            $table->string('status', 16)->default('posted');
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('vehicle_id', 'vfix_exp_vehicle_fk')->references('id')->on('vehicles')->restrictOnDelete();
            $table->foreign('expense_category_id', 'vfix_exp_cat_fk')
                ->references('id')->on('expense_categories')->nullOnDelete();
            $table->foreign('payment_account_id', 'vfix_exp_payacct_fk')
                ->references('id')->on('payment_accounts')->nullOnDelete();
            $table->foreign('journal_entry_id', 'vfix_exp_je_fk')
                ->references('id')->on('journal_entries')->nullOnDelete();
            $table->unique(['company_id', 'client_uuid'], 'vfix_exp_client_uuid_uq');
            $table->index(['company_id', 'vehicle_id', 'expense_date'], 'vfix_exp_vehicle_date_idx');
        });

        Schema::table('driver_compensation_entries', function (Blueprint $table) {
            $table->string('posting_status', 32)->default('unposted')->after('notes');
            $table->unsignedBigInteger('journal_entry_id')->nullable()->after('posting_status');
            $table->unsignedBigInteger('payment_journal_entry_id')->nullable()->after('journal_entry_id');
            $table->decimal('paid_amount', 14, 2)->default(0)->after('payment_journal_entry_id');
            $table->foreign('journal_entry_id', 'dce_je_fk')->references('id')->on('journal_entries')->nullOnDelete();
            $table->foreign('payment_journal_entry_id', 'dce_pay_je_fk')->references('id')->on('journal_entries')->nullOnDelete();
        });

        Schema::table('trip_advances', function (Blueprint $table) {
            $table->unsignedBigInteger('payment_account_id')->nullable()->after('notes');
            $table->string('posting_status', 32)->default('unposted')->after('payment_account_id');
            $table->unsignedBigInteger('journal_entry_id')->nullable()->after('posting_status');
            $table->foreign('payment_account_id', 'trip_adv_payacct_fk')
                ->references('id')->on('payment_accounts')->nullOnDelete();
            $table->foreign('journal_entry_id', 'trip_adv_je_fk')
                ->references('id')->on('journal_entries')->nullOnDelete();
        });

        Schema::table('driver_advance_settlements', function (Blueprint $table) {
            $table->string('posting_status', 32)->default('unposted')->after('missing_settlement_evidence');
            $table->unsignedBigInteger('utilization_journal_entry_id')->nullable()->after('posting_status');
            $table->unsignedBigInteger('return_journal_entry_id')->nullable()->after('utilization_journal_entry_id');
            $table->unsignedBigInteger('reimbursement_accrual_journal_entry_id')->nullable()->after('return_journal_entry_id');
            $table->foreign('utilization_journal_entry_id', 'das_util_je_fk')
                ->references('id')->on('journal_entries')->nullOnDelete();
            $table->foreign('return_journal_entry_id', 'das_ret_je_fk')
                ->references('id')->on('journal_entries')->nullOnDelete();
            $table->foreign('reimbursement_accrual_journal_entry_id', 'das_reimb_je_fk')
                ->references('id')->on('journal_entries')->nullOnDelete();
        });

        Schema::table('trip_expenses', function (Blueprint $table) {
            $table->string('posting_status', 32)->default('unposted')->after('notes');
            $table->unsignedBigInteger('journal_entry_id')->nullable()->after('posting_status');
            $table->boolean('settled_against_advance')->default(false)->after('journal_entry_id');
            $table->unsignedBigInteger('advance_settlement_id')->nullable()->after('settled_against_advance');
            $table->foreign('journal_entry_id', 'trip_exp_je_fk')
                ->references('id')->on('journal_entries')->nullOnDelete();
            $table->foreign('advance_settlement_id', 'trip_exp_das_fk')
                ->references('id')->on('driver_advance_settlements')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('trip_expenses', function (Blueprint $table) {
            $table->dropForeign('trip_exp_je_fk');
            $table->dropForeign('trip_exp_das_fk');
            $table->dropColumn(['posting_status', 'journal_entry_id', 'settled_against_advance', 'advance_settlement_id']);
        });

        Schema::table('driver_advance_settlements', function (Blueprint $table) {
            $table->dropForeign('das_util_je_fk');
            $table->dropForeign('das_ret_je_fk');
            $table->dropForeign('das_reimb_je_fk');
            $table->dropColumn([
                'posting_status',
                'utilization_journal_entry_id',
                'return_journal_entry_id',
                'reimbursement_accrual_journal_entry_id',
            ]);
        });

        Schema::table('trip_advances', function (Blueprint $table) {
            $table->dropForeign('trip_adv_payacct_fk');
            $table->dropForeign('trip_adv_je_fk');
            $table->dropColumn(['payment_account_id', 'posting_status', 'journal_entry_id']);
        });

        Schema::table('driver_compensation_entries', function (Blueprint $table) {
            $table->dropForeign('dce_je_fk');
            $table->dropForeign('dce_pay_je_fk');
            $table->dropColumn(['posting_status', 'journal_entry_id', 'payment_journal_entry_id', 'paid_amount']);
        });

        Schema::dropIfExists('vehicle_fixed_expenses');
        Schema::dropIfExists('driver_salary_payments');
        Schema::dropIfExists('driver_salary_records');
        Schema::dropIfExists('driver_salary_history');
        Schema::dropIfExists('fastag_transactions');
        Schema::dropIfExists('fastag_accounts');
        Schema::dropIfExists('loan_payments');
        Schema::dropIfExists('loan_installments');
        Schema::dropIfExists('vehicle_loans');
    }
};
