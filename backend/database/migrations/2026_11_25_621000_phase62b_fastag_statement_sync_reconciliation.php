<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Phase 6.2B — statement import staging, sync cursors, reconciliation allocations.
 * Additive only. Manual FASTag ledger unchanged. No live bank credentials.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fastag_statement_mapping_profiles', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 64);
            $table->string('name', 160);
            $table->unsignedInteger('version')->default(1);
            $table->string('provider_hint', 64)->nullable(); // generic|test|custom — never invent live bank formats
            $table->json('column_map'); // logical_field => header label / index
            $table->json('locale_labels')->nullable(); // en/hi/gu header aliases
            $table->string('timezone', 64)->default('Asia/Kolkata');
            $table->string('amount_mode', 32)->default('signed'); // signed|debit_credit_columns
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'code', 'version'], 'fastag_map_prof_co_code_ver_uq');
        });

        Schema::create('fastag_statement_imports', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('fastag_account_id')->nullable();
            $table->unsignedBigInteger('fastag_connection_id')->nullable();
            $table->unsignedBigInteger('mapping_profile_id')->nullable();
            $table->string('status', 32)->default('uploaded');
            // uploaded|inspected|mapped|validated|staged|failed|cancelled
            $table->string('original_filename', 255);
            $table->string('safe_filename', 255);
            $table->string('disk', 32)->default('local');
            $table->string('storage_path', 512);
            $table->string('mime_type', 128)->nullable();
            $table->unsignedInteger('byte_size')->default(0);
            $table->string('content_sha256', 64);
            $table->string('file_format', 16); // xlsx|csv
            $table->string('idempotency_key', 191)->nullable();
            $table->date('statement_from')->nullable();
            $table->date('statement_to')->nullable();
            $table->unsignedInteger('row_count')->default(0);
            $table->unsignedInteger('staged_count')->default(0);
            $table->unsignedInteger('issue_count')->default(0);
            $table->boolean('duplicate_content')->default(false);
            $table->boolean('overlapping_range')->default(false);
            $table->boolean('financial_posting_blocked')->default(true);
            $table->json('preview')->nullable();
            $table->json('issues')->nullable();
            $table->json('summary')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('fastag_account_id', 'fastag_stmt_acct_fk')
                ->references('id')->on('fastag_accounts')->nullOnDelete();
            $table->foreign('fastag_connection_id', 'fastag_stmt_conn_fk')
                ->references('id')->on('fastag_connections')->nullOnDelete();
            $table->foreign('mapping_profile_id', 'fastag_stmt_map_fk')
                ->references('id')->on('fastag_statement_mapping_profiles')->nullOnDelete();
            $table->unique(['company_id', 'idempotency_key'], 'fastag_stmt_idem_uq');
            $table->index(['company_id', 'content_sha256'], 'fastag_stmt_sha_idx');
            $table->index(['company_id', 'status'], 'fastag_stmt_status_idx');
        });

        Schema::create('fastag_staged_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('statement_import_id')->nullable();
            $table->unsignedBigInteger('fastag_sync_run_id')->nullable();
            $table->unsignedBigInteger('fastag_connection_id')->nullable();
            $table->unsignedBigInteger('fastag_account_id')->nullable();
            $table->string('channel', 32); // statement_import|bank_api
            $table->string('provider_code', 64)->nullable();
            $table->string('provider_account_ref', 191)->nullable();
            $table->string('external_transaction_id', 191)->nullable();
            $table->string('external_tag_id', 191)->nullable();
            $table->string('vehicle_registration_raw', 64)->nullable();
            $table->string('vehicle_registration_normalized', 64)->nullable();
            $table->unsignedBigInteger('matched_vehicle_id')->nullable();
            $table->unsignedBigInteger('suggested_trip_id')->nullable();
            $table->string('vehicle_match_status', 32)->default('unmatched');
            // unmatched|matched|ambiguous|review_required
            $table->string('plaza_id', 64)->nullable();
            $table->string('plaza_name', 191)->nullable();
            $table->string('transaction_type', 32)->default('unknown');
            $table->decimal('amount', 18, 2);
            $table->string('currency', 3)->default('INR');
            $table->string('debit_credit', 8)->nullable(); // debit|credit
            $table->timestamp('transaction_at')->nullable();
            $table->timestamp('provider_posted_at')->nullable();
            $table->date('accounting_date')->nullable();
            $table->string('original_reference', 191)->nullable();
            $table->string('provider_status', 32)->nullable();
            $table->string('source_evidence_ref', 255)->nullable();
            $table->unsignedInteger('source_row')->nullable();
            $table->string('worksheet_name', 128)->nullable();
            $table->string('row_fingerprint', 64)->nullable();
            $table->json('raw_values')->nullable();
            $table->json('normalized')->nullable();
            $table->string('validation_status', 32)->default('pending');
            // pending|valid|invalid
            $table->string('reconciliation_status', 32)->default('unmatched');
            // unmatched|match_suggested|matched|partially_matched|duplicate|conflict|review_required
            $table->boolean('journal_created')->default(false);
            $table->unsignedBigInteger('posted_fastag_transaction_id')->nullable();
            $table->json('issues')->nullable();
            $table->timestamps();

            $table->foreign('statement_import_id', 'fastag_staged_import_fk')
                ->references('id')->on('fastag_statement_imports')->cascadeOnDelete();
            $table->foreign('fastag_sync_run_id', 'fastag_staged_sync_fk')
                ->references('id')->on('fastag_sync_runs')->nullOnDelete();
            $table->foreign('fastag_connection_id', 'fastag_staged_conn_fk')
                ->references('id')->on('fastag_connections')->nullOnDelete();
            $table->foreign('fastag_account_id', 'fastag_staged_acct_fk')
                ->references('id')->on('fastag_accounts')->nullOnDelete();
            $table->foreign('matched_vehicle_id', 'fastag_staged_veh_fk')
                ->references('id')->on('vehicles')->nullOnDelete();
            $table->foreign('posted_fastag_transaction_id', 'fastag_staged_posted_fk')
                ->references('id')->on('fastag_transactions')->nullOnDelete();

            // Provider/account-scoped external id uniqueness (nullable external allowed multiple unknowns)
            $table->unique(
                ['company_id', 'channel', 'provider_code', 'provider_account_ref', 'external_transaction_id'],
                'fastag_staged_ext_uq'
            );
            $table->unique(['company_id', 'row_fingerprint'], 'fastag_staged_row_fp_uq');
            $table->index(['company_id', 'reconciliation_status'], 'fastag_staged_recon_idx');
            $table->index(['company_id', 'fastag_account_id', 'transaction_at'], 'fastag_staged_acct_time_idx');
        });

        Schema::create('fastag_reconciliation_allocations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('reconciliation_link_id')->nullable();
            $table->unsignedBigInteger('staged_transaction_id');
            $table->unsignedBigInteger('manual_fastag_transaction_id')->nullable();
            $table->unsignedBigInteger('online_toll_payment_id')->nullable();
            $table->decimal('allocated_amount', 18, 2);
            $table->string('currency', 3)->default('INR');
            $table->string('status', 32)->default('active'); // active|released|superseded
            $table->json('evidence')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('reconciliation_link_id', 'fastag_alloc_link_fk')
                ->references('id')->on('fastag_reconciliation_links')->nullOnDelete();
            $table->foreign('staged_transaction_id', 'fastag_alloc_staged_fk')
                ->references('id')->on('fastag_staged_transactions')->restrictOnDelete();
            $table->foreign('manual_fastag_transaction_id', 'fastag_alloc_manual_fk')
                ->references('id')->on('fastag_transactions')->nullOnDelete();
            $table->foreign('online_toll_payment_id', 'fastag_alloc_online_fk')
                ->references('id')->on('online_toll_payments')->nullOnDelete();

            // One allocation row per staged transaction (release deletes or supersedes in place).
            $table->unique(['staged_transaction_id'], 'fastag_alloc_staged_uq');
            $table->index(['company_id', 'manual_fastag_transaction_id'], 'fastag_alloc_manual_idx');
        });

        Schema::table('fastag_connections', function (Blueprint $table) {
            $table->string('sync_cursor', 191)->nullable()->after('last_error_message');
            $table->timestamp('last_successful_sync_at')->nullable()->after('sync_cursor');
            $table->timestamp('sync_locked_at')->nullable()->after('last_successful_sync_at');
            $table->string('sync_lock_token', 64)->nullable()->after('sync_locked_at');
        });

        Schema::table('fastag_sync_runs', function (Blueprint $table) {
            $table->unsignedInteger('staged_count')->default(0)->after('fetched_count');
            $table->unsignedInteger('duplicate_count')->default(0)->after('staged_count');
            $table->unsignedInteger('retry_count')->default(0)->after('duplicate_count');
            $table->string('next_cursor', 191)->nullable()->after('cursor');
            $table->string('error_code', 64)->nullable()->after('summary');
            $table->text('error_message')->nullable()->after('error_code');
            $table->string('idempotency_key', 191)->nullable()->after('error_message');
            $table->index(['company_id', 'idempotency_key'], 'fastag_sync_idem_idx');
        });

        Schema::table('fastag_reconciliation_links', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->after('id');
            $table->unsignedBigInteger('staged_transaction_id')->nullable()->after('manual_fastag_transaction_id');
            $table->unsignedBigInteger('fastag_account_id')->nullable()->after('fastag_connection_id');
            $table->string('link_type', 32)->default('individual')->after('fastag_account_id');
            // individual|aggregate|online_toll|wallet|refund
            $table->decimal('manual_amount', 18, 2)->nullable()->after('match_method');
            $table->decimal('staged_total', 18, 2)->nullable()->after('manual_amount');
            $table->decimal('difference_amount', 18, 2)->nullable()->after('staged_total');
            $table->boolean('expense_already_recognized')->default(false)->after('difference_amount');
            $table->boolean('journal_created_on_approve')->default(false)->after('expense_already_recognized');
            $table->unsignedBigInteger('approved_by')->nullable()->after('reviewed_at');
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->string('approval_status', 32)->default('none')->after('approved_at');
            // none|pending|approved|rejected

            $table->foreign('staged_transaction_id', 'fastag_recon_staged_fk')
                ->references('id')->on('fastag_staged_transactions')->nullOnDelete();
            $table->foreign('fastag_account_id', 'fastag_recon_acct_fk')
                ->references('id')->on('fastag_accounts')->nullOnDelete();
            $table->foreign('approved_by', 'fastag_recon_approved_fk')
                ->references('id')->on('users')->nullOnDelete();
        });

        // System generic mapping profile (company_id null)
        DB::table('fastag_statement_mapping_profiles')->insert([
            'uuid' => (string) Str::uuid(),
            'company_id' => null,
            'code' => 'generic_v1',
            'name' => 'Generic FASTag statement (synthetic)',
            'version' => 1,
            'provider_hint' => 'generic',
            'column_map' => json_encode([
                'transaction_at' => ['Txn Date', 'Date', 'તારીખ', 'तारीख'],
                'amount' => ['Amount', 'રકમ', 'राशि'],
                'debit' => ['Debit', 'ડેબિટ', 'डेबिट'],
                'credit' => ['Credit', 'ક્રેડિટ', 'क्रेडिट'],
                'transaction_type' => ['Type', 'પ્રકાર', 'प्रकार'],
                'external_transaction_id' => ['Txn ID', 'Transaction ID', 'ટ્રાન્ઝેક્શન આઈડી'],
                'external_tag_id' => ['Tag ID', 'FASTag ID'],
                'vehicle_registration' => ['Vehicle', 'Registration', 'વાહન', 'वाहन'],
                'plaza_name' => ['Plaza', 'Toll Plaza', 'પ્લાઝા', 'प्लाजा'],
                'original_reference' => ['Reference', 'Ref', 'સંદર્ભ'],
            ], JSON_THROW_ON_ERROR),
            'locale_labels' => json_encode([
                'en' => ['Date', 'Amount', 'Debit', 'Credit', 'Type', 'Txn ID'],
                'hi' => ['तारीख', 'राशि', 'डेबिट', 'क्रेडिट', 'प्रकार'],
                'gu' => ['તારીખ', 'રકમ', 'ડેબિટ', 'ક્રેડિટ', 'પ્રકાર'],
            ], JSON_THROW_ON_ERROR),
            'timezone' => 'Asia/Kolkata',
            'amount_mode' => 'debit_credit_columns',
            'is_system' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if (Schema::hasTable('saas_feature_catalog')) {
            $features = [
                [
                    'code' => 'fastag.statement_import',
                    'name' => 'FASTag statement import',
                    'module_group' => 'fastag',
                    'availability' => 'available',
                    'is_active' => true,
                    'sort_order' => 199,
                ],
            ];
            foreach ($features as $row) {
                $exists = DB::table('saas_feature_catalog')->where('code', $row['code'])->exists();
                if (! $exists) {
                    DB::table('saas_feature_catalog')->insert(array_merge($row, [
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]));
                }
            }

            // Promote synthetic sync + trip suggestion features (live banks still disabled in adapter registry).
            DB::table('saas_feature_catalog')->where('code', 'fastag.auto_sync')->update([
                'availability' => 'available',
                'name' => 'FASTag sync (test/synthetic providers)',
                'updated_at' => now(),
            ]);
            DB::table('saas_feature_catalog')->where('code', 'fastag.trip_matching')->update([
                'availability' => 'available',
                'name' => 'FASTag trip matching suggestions',
                'updated_at' => now(),
            ]);
        }
        // balance_alerts + gps_reconciliation remain planned
    }

    public function down(): void
    {
        Schema::table('fastag_reconciliation_links', function (Blueprint $table) {
            $table->dropForeign('fastag_recon_staged_fk');
            $table->dropForeign('fastag_recon_acct_fk');
            $table->dropForeign('fastag_recon_approved_fk');
            $table->dropColumn([
                'uuid', 'staged_transaction_id', 'fastag_account_id', 'link_type',
                'manual_amount', 'staged_total', 'difference_amount',
                'expense_already_recognized', 'journal_created_on_approve',
                'approved_by', 'approved_at', 'approval_status',
            ]);
        });

        Schema::table('fastag_sync_runs', function (Blueprint $table) {
            $table->dropIndex('fastag_sync_idem_idx');
            $table->dropColumn([
                'staged_count', 'duplicate_count', 'retry_count', 'next_cursor',
                'error_code', 'error_message', 'idempotency_key',
            ]);
        });

        Schema::table('fastag_connections', function (Blueprint $table) {
            $table->dropColumn(['sync_cursor', 'last_successful_sync_at', 'sync_locked_at', 'sync_lock_token']);
        });

        Schema::dropIfExists('fastag_reconciliation_allocations');
        Schema::dropIfExists('fastag_staged_transactions');
        Schema::dropIfExists('fastag_statement_imports');
        Schema::dropIfExists('fastag_statement_mapping_profiles');

        if (Schema::hasTable('saas_feature_catalog')) {
            DB::table('saas_feature_catalog')->where('code', 'fastag.statement_import')->delete();
            DB::table('saas_feature_catalog')->where('code', 'fastag.auto_sync')->update([
                'availability' => 'planned',
                'updated_at' => now(),
            ]);
            DB::table('saas_feature_catalog')->where('code', 'fastag.trip_matching')->update([
                'availability' => 'planned',
                'updated_at' => now(),
            ]);
        }
    }
};
