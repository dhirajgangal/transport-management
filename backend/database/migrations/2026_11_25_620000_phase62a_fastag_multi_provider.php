<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6.2A — Manual-first multi-bank FASTag foundation (additive).
 * Does not recreate financial ledgers; connections are optional.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fastag_providers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 160);
            $table->string('status', 32)->default('available'); // available|planned|disabled
            $table->boolean('supports_live_api')->default(false);
            $table->json('capabilities')->nullable();
            $table->unsignedInteger('sort_order')->default(100);
            $table->timestamps();
        });

        Schema::create('fastag_connections', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('fastag_provider_id')->constrained('fastag_providers')->restrictOnDelete();
            $table->string('display_name', 160);
            $table->string('status', 32)->default('draft'); // draft|verified|error|revoked
            $table->text('credential_ciphertext')->nullable(); // encrypted; never returned decrypted
            $table->string('credential_fingerprint', 64)->nullable();
            $table->json('capabilities_snapshot')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('last_error_code', 64)->nullable();
            $table->string('last_error_message', 500)->nullable();
            $table->json('meta')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'status'], 'fastag_conn_company_status_idx');
            $table->index(['company_id', 'fastag_provider_id'], 'fastag_conn_provider_idx');
        });

        Schema::create('fastag_vehicle_mappings', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('fastag_account_id')->constrained('fastag_accounts')->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->restrictOnDelete();
            $table->string('external_tag_id', 128)->nullable();
            $table->string('masked_tag_id', 64)->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->boolean('is_primary')->default(true);
            $table->string('source', 32)->default('manual'); // manual|provider|import
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'vehicle_id', 'effective_from'], 'fastag_map_vehicle_eff_idx');
            $table->index(['company_id', 'fastag_account_id', 'effective_from'], 'fastag_map_acct_eff_idx');
        });

        Schema::create('fastag_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('fastag_connection_id')->nullable();
            $table->string('run_type', 32)->default('retrieve'); // retrieve|discover|verify
            $table->string('status', 32)->default('completed'); // queued|running|completed|failed
            $table->unsignedInteger('fetched_count')->default(0);
            $table->unsignedInteger('journal_created_count')->default(0); // must stay 0 in 6.2A retrieve
            $table->string('cursor', 191)->nullable();
            $table->json('summary')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('fastag_connection_id', 'fastag_sync_conn_fk')
                ->references('id')->on('fastag_connections')->nullOnDelete();
            $table->index(['company_id', 'fastag_connection_id', 'id'], 'fastag_sync_conn_idx');
        });

        // Reconciliation link stubs for Phase 6.2B (no auto-match in 6.2A).
        Schema::create('fastag_reconciliation_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('manual_fastag_transaction_id')->nullable();
            $table->unsignedBigInteger('online_toll_payment_id')->nullable();
            $table->string('provider_external_transaction_id', 191)->nullable();
            $table->unsignedBigInteger('fastag_connection_id')->nullable();
            $table->string('match_status', 32)->default('pending_review'); // pending_review|matched|rejected
            $table->string('match_method', 64)->nullable();
            $table->json('evidence')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->foreign('manual_fastag_transaction_id', 'fastag_recon_manual_fk')
                ->references('id')->on('fastag_transactions')->nullOnDelete();
            $table->foreign('online_toll_payment_id', 'fastag_recon_online_fk')
                ->references('id')->on('online_toll_payments')->nullOnDelete();
            $table->foreign('fastag_connection_id', 'fastag_recon_conn_fk')
                ->references('id')->on('fastag_connections')->nullOnDelete();
            $table->index(['company_id', 'match_status'], 'fastag_recon_status_idx');
        });

        Schema::table('fastag_accounts', function (Blueprint $table) {
            $table->unsignedBigInteger('fastag_connection_id')->nullable()->after('vehicle_id');
            $table->unsignedBigInteger('fastag_provider_id')->nullable()->after('fastag_connection_id');
            $table->string('wallet_scope', 32)->default('individual')->after('name'); // individual|shared
            $table->boolean('opening_balance_known')->default(true)->after('opening_balance');
            $table->decimal('provider_verified_balance', 14, 2)->nullable()->after('opening_balance_known');
            $table->timestamp('provider_verified_balance_at')->nullable()->after('provider_verified_balance');
            $table->string('provider_account_ref', 191)->nullable()->after('masked_tag_id');
            $table->string('custom_provider_name', 160)->nullable()->after('provider_name');

            $table->foreign('fastag_connection_id', 'fastag_acct_conn_fk')
                ->references('id')->on('fastag_connections')->nullOnDelete();
            $table->foreign('fastag_provider_id', 'fastag_acct_provider_fk')
                ->references('id')->on('fastag_providers')->nullOnDelete();
        });

        Schema::table('fastag_transactions', function (Blueprint $table) {
            $table->string('source', 32)->default('manual')->after('transaction_type'); // manual|statement_import|bank_api
            $table->string('granularity', 32)->default('individual_transaction')->after('source');
            $table->unsignedBigInteger('vehicle_id')->nullable()->after('trip_expense_id');
            $table->date('accounting_date')->nullable()->after('transaction_date');
            $table->timestamp('transaction_at')->nullable()->after('accounting_date');
            $table->string('funding_source', 32)->nullable()->after('payment_account_id'); // wallet|payment_account|liability
            $table->string('external_transaction_id', 191)->nullable()->after('client_uuid');
            $table->string('payment_reference', 191)->nullable()->after('external_transaction_id');
            $table->string('plaza_id', 64)->nullable();
            $table->string('plaza_name', 160)->nullable();
            $table->string('evidence_path', 255)->nullable();
            $table->unsignedBigInteger('fastag_connection_id')->nullable();
            $table->json('meta')->nullable();

            $table->foreign('vehicle_id', 'fastag_txn_vehicle_fk')
                ->references('id')->on('vehicles')->nullOnDelete();
            $table->foreign('fastag_connection_id', 'fastag_txn_conn_fk')
                ->references('id')->on('fastag_connections')->nullOnDelete();
            // External IDs are unique per company+connection when present (enforced in service;
            // nullable columns make a DB unique brittle across manual rows).
            $table->index(
                ['company_id', 'fastag_connection_id', 'external_transaction_id'],
                'fastag_txn_ext_id_idx',
            );
            $table->index(['company_id', 'source', 'granularity'], 'fastag_txn_source_gran_idx');
            $table->index(['company_id', 'vehicle_id', 'transaction_date'], 'fastag_txn_vehicle_date_idx');
        });

        $now = now();
        DB::table('fastag_providers')->insert([
            [
                'code' => 'manual',
                'name' => 'Manual / unspecified bank',
                'status' => 'available',
                'supports_live_api' => false,
                'capabilities' => json_encode(['manual_entry' => true]),
                'sort_order' => 10,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'custom',
                'name' => 'Custom provider name',
                'status' => 'available',
                'supports_live_api' => false,
                'capabilities' => json_encode(['manual_entry' => true, 'custom_name' => true]),
                'sort_order' => 20,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'test',
                'name' => 'Synthetic test provider',
                'status' => 'available',
                'supports_live_api' => false,
                'capabilities' => json_encode([
                    'verify_connection' => true,
                    'discover_accounts' => true,
                    'discover_mappings' => true,
                    'retrieve_transactions' => true,
                    'retrieve_balance' => true,
                    'live_bank_api' => false,
                    'auto_journal' => false,
                ]),
                'sort_order' => 30,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'hdfc',
                'name' => 'HDFC FASTag (planned live API)',
                'status' => 'planned',
                'supports_live_api' => false,
                'capabilities' => json_encode(['live_bank_api' => false, 'pending_official_access' => true]),
                'sort_order' => 100,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'icici',
                'name' => 'ICICI FASTag (planned live API)',
                'status' => 'planned',
                'supports_live_api' => false,
                'capabilities' => json_encode(['live_bank_api' => false, 'pending_official_access' => true]),
                'sort_order' => 110,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'sbi',
                'name' => 'SBI FASTag (planned live API)',
                'status' => 'planned',
                'supports_live_api' => false,
                'capabilities' => json_encode(['live_bank_api' => false, 'pending_official_access' => true]),
                'sort_order' => 120,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        if (Schema::hasTable('saas_feature_catalog')) {
            $features = [
                ['code' => 'fastag.auto_sync', 'name' => 'FASTag auto sync', 'module_group' => 'fastag', 'availability' => 'planned', 'sort_order' => 200],
                ['code' => 'fastag.multi_provider', 'name' => 'FASTag multi-provider connections', 'module_group' => 'fastag', 'availability' => 'available', 'sort_order' => 201],
                ['code' => 'fastag.trip_matching', 'name' => 'FASTag trip matching', 'module_group' => 'fastag', 'availability' => 'planned', 'sort_order' => 202],
                ['code' => 'fastag.balance_alerts', 'name' => 'FASTag balance alerts', 'module_group' => 'fastag', 'availability' => 'planned', 'sort_order' => 203],
                ['code' => 'fastag.gps_reconciliation', 'name' => 'FASTag GPS reconciliation', 'module_group' => 'fastag', 'availability' => 'planned', 'sort_order' => 204],
            ];
            foreach ($features as $f) {
                $exists = DB::table('saas_feature_catalog')->where('code', $f['code'])->exists();
                if (! $exists) {
                    DB::table('saas_feature_catalog')->insert(array_merge($f, [
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]));
                }
            }
        }

        // Existing accounts: opening known when previously stored (including 0.00).
        DB::table('fastag_accounts')->update(['opening_balance_known' => true, 'wallet_scope' => DB::raw("CASE WHEN vehicle_id IS NULL THEN 'shared' ELSE 'individual' END")]);
    }

    public function down(): void
    {
        Schema::table('fastag_transactions', function (Blueprint $table) {
            $table->dropForeign('fastag_txn_vehicle_fk');
            $table->dropForeign('fastag_txn_conn_fk');
            $table->dropIndex('fastag_txn_ext_id_idx');
            $table->dropIndex('fastag_txn_source_gran_idx');
            $table->dropIndex('fastag_txn_vehicle_date_idx');
            $table->dropColumn([
                'source', 'granularity', 'vehicle_id', 'accounting_date', 'transaction_at',
                'funding_source', 'external_transaction_id', 'payment_reference',
                'plaza_id', 'plaza_name', 'evidence_path', 'fastag_connection_id', 'meta',
            ]);
        });

        Schema::table('fastag_accounts', function (Blueprint $table) {
            $table->dropForeign('fastag_acct_conn_fk');
            $table->dropForeign('fastag_acct_provider_fk');
            $table->dropColumn([
                'fastag_connection_id', 'fastag_provider_id', 'wallet_scope',
                'opening_balance_known', 'provider_verified_balance', 'provider_verified_balance_at',
                'provider_account_ref', 'custom_provider_name',
            ]);
        });

        Schema::dropIfExists('fastag_reconciliation_links');
        Schema::dropIfExists('fastag_sync_runs');
        Schema::dropIfExists('fastag_vehicle_mappings');
        Schema::dropIfExists('fastag_connections');
        Schema::dropIfExists('fastag_providers');
    }
};
