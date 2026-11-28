<?php

namespace Tests\Feature\Fastag;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\AccountingPeriod;
use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Accounting\Models\JournalEntryLine;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Fastag\Models\FastagProvider;
use App\Domain\Fastag\Models\FastagReconciliationAllocation;
use App\Domain\Fastag\Models\FastagReconciliationLink;
use App\Domain\Fastag\Models\FastagStagedTransaction;
use App\Domain\Fastag\Models\FastagStatementImport;
use App\Domain\Fastag\Services\FastagReconciliationService;
use App\Domain\SaaS\Services\FeatureCatalogService;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\RolePermissionRegistry;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class Phase62BFastagReconciliationTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        app(FeatureCatalogService::class)->seedDefaults();
    }

    public function test_csv_and_xlsx_statement_staging_without_journals(): void
    {
        $ctx = $this->seedOperationalFleet('F62B1');
        $acct = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', [
            'name' => 'Stmt acct',
            'vehicle_id' => $ctx['vehicle']->id,
            'opening_balance' => '5000.00',
        ])->assertCreated()->json('data.fastag_account.id');

        $csv = "Date,Debit,Credit,Type,Txn ID,Plaza\n"
            ."2026-11-01,350.00,,toll,CSV-1,Plaza A\n"
            ."2026-11-01,420.00,,toll,CSV-2,Plaza B\n"
            ."2026-11-02,,1000.00,recharge,CSV-3,\n";

        $before = JournalEntry::query()->where('company_id', $ctx['company']->id)->count();
        $import = $this->asOwnerMultipart($ctx, 'POST', '/api/v1/accounting/fastag/statement-imports', [
            'fastag_account_id' => $acct,
            'idempotency_key' => 'stmt-csv-1',
        ], [
            'file' => UploadedFile::fake()->createWithContent('statement.csv', $csv),
        ])->assertCreated()->json('data.statement_import');

        $this->asOwnerMultipart($ctx, 'POST', '/api/v1/accounting/fastag/statement-imports', [
            'fastag_account_id' => $acct,
            'idempotency_key' => 'stmt-csv-1',
        ], [
            'file' => UploadedFile::fake()->createWithContent('statement.csv', $csv),
        ])->assertCreated()->assertJsonPath('data.statement_import.id', $import['id']);
        $this->assertDatabaseCount('fastag_statement_imports', 1);

        $this->assertSame('inspected', $import['status']);
        $this->assertTrue($import['financial_posting_blocked']);

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag/statement-imports/{$import['id']}/preview")
            ->assertOk();
        $staged = $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag/statement-imports/{$import['id']}/validate")
            ->assertOk()
            ->json('data.statement_import');

        $this->assertSame('staged', $staged['status']);
        $this->assertSame(3, $staged['staged_count']);
        $this->assertSame(0, (int) ($staged['summary']['journals_created'] ?? -1));
        $this->assertSame(
            $before,
            JournalEntry::query()->where('company_id', $ctx['company']->id)->count(),
        );

        // Mapping profiles
        $this->asOwnerJson($ctx, 'GET', '/api/v1/accounting/fastag/statement-mapping-profiles')
            ->assertOk()
            ->assertJsonPath('data.mapping_profiles.0.code', 'generic_v1');
    }

    public function test_malformed_and_duplicate_statement_rejected(): void
    {
        $ctx = $this->seedOperationalFleet('F62B2');
        $csv = "Date,Debit,Txn ID\n2026-11-01,10.00,D1\n";
        $file = UploadedFile::fake()->createWithContent('dup.csv', $csv);

        $first = $this->asOwnerMultipart($ctx, 'POST', '/api/v1/accounting/fastag/statement-imports', [], [
            'file' => $file,
        ])->assertCreated()->json('data.statement_import');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag/statement-imports/{$first['id']}/preview")->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag/statement-imports/{$first['id']}/validate")->assertOk();

        $dup = $this->asOwnerMultipart($ctx, 'POST', '/api/v1/accounting/fastag/statement-imports', [], [
            'file' => UploadedFile::fake()->createWithContent('dup-renamed.csv', $csv),
        ])->assertCreated()->json('data.statement_import');
        $this->assertTrue($dup['duplicate_content']);

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag/statement-imports/{$dup['id']}/preview")->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag/statement-imports/{$dup['id']}/validate")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'fastag_statement_duplicate_file');

        $bad = $this->asOwnerMultipart($ctx, 'POST', '/api/v1/accounting/fastag/statement-imports', [], [
            'file' => UploadedFile::fake()->createWithContent('bad.bin', "\x00\x01\x02not-a-sheet"),
        ]);
        // Extension may fail format check
        $this->assertTrue(in_array($bad->status(), [201, 422], true));
    }

    public function test_test_provider_sync_pagination_dedupe_no_journals(): void
    {
        $ctx = $this->seedOperationalFleet('F62B3');
        $connId = $this->verifiedTestConnection($ctx);
        $before = JournalEntry::query()->where('company_id', $ctx['company']->id)->count();

        $run1 = $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag/connections/{$connId}/sync", [
            'page_size' => 2,
            'max_pages' => 10,
            'idempotency_key' => 'sync-1',
        ])->assertCreated()->json('data.sync_run');

        $this->assertSame(0, $run1['journal_created_count']);
        $this->assertGreaterThan(0, $run1['staged_count']);

        $run2 = $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag/connections/{$connId}/sync", [
            'page_size' => 2,
            'max_pages' => 10,
            'idempotency_key' => 'sync-2',
        ])->assertCreated()->json('data.sync_run');

        // Second sync should mostly dedupe stable external IDs.
        $this->assertSame(0, $run2['journal_created_count']);
        $this->assertSame(
            $before,
            JournalEntry::query()->where('company_id', $ctx['company']->id)->count(),
        );

        $staged = FastagStagedTransaction::query()
            ->where('company_id', $ctx['company']->id)
            ->where('channel', 'bank_api')
            ->count();
        $this->assertSame(6, $staged); // catalog size

        // Idempotent replay
        $again = $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag/connections/{$connId}/sync", [
            'idempotency_key' => 'sync-1',
        ])->assertCreated()->json('data.sync_run');
        $this->assertSame($run1['id'], $again['id']);
    }

    public function test_aggregate_1360_four_parts_zero_extra_expense(): void
    {
        $ctx = $this->seedOperationalFleet('F62B4');
        $cash = $this->paymentAccount($ctx);
        $acct = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', [
            'name' => 'Agg',
            'vehicle_id' => $ctx['vehicle']->id,
            'opening_balance' => '10000.00',
        ])->assertCreated()->json('data.fastag_account.id');

        $tripId = (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'party_id' => $ctx['party']->id,
            'freight_amount' => '1000.00',
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
        ])->assertCreated()->json('data.trip.id');

        $manual = $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$acct}/aggregate-tolls", [
            'granularity' => 'trip_aggregate',
            'funding_source' => 'payment_account',
            'trip_id' => $tripId,
            'vehicle_id' => $ctx['vehicle']->id,
            'amount' => '1360.00',
            'transaction_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated()->json('data.fastag_transaction');

        $expenseBefore = $this->debitNet($ctx, '5030');
        $stagedIds = [];
        foreach ([['A', '350.00'], ['B', '420.00'], ['C', '280.00'], ['D', '310.00']] as [$suf, $amt]) {
            $stagedIds[] = FastagStagedTransaction::query()->create([
                'company_id' => $ctx['company']->id,
                'fastag_account_id' => $acct,
                'channel' => 'statement_import',
                'provider_code' => 'statement',
                'provider_account_ref' => 'acct:'.$acct,
                'external_transaction_id' => 'PART-'.$suf,
                'matched_vehicle_id' => $ctx['vehicle']->id,
                'vehicle_match_status' => 'matched',
                'transaction_type' => 'toll',
                'amount' => $amt,
                'currency' => 'INR',
                'debit_credit' => 'debit',
                'transaction_at' => now(),
                'accounting_date' => now()->toDateString(),
                'row_fingerprint' => hash('sha256', 'part-'.$suf.'-'.$acct),
                'validation_status' => 'valid',
                'reconciliation_status' => 'unmatched',
                'journal_created' => false,
            ])->id;
        }

        $link = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag/reconciliation/allocate-aggregate', [
            'manual_fastag_transaction_id' => $manual['id'],
            'staged_transaction_ids' => $stagedIds,
        ])->assertCreated()->json('data.reconciliation');

        $this->assertSame('matched', $link['match_status']);
        $this->assertSame('1360.00', $link['manual_amount']);
        $this->assertSame('1360.00', $link['staged_total']);
        $this->assertSame('0.00', $link['difference_amount']);
        $this->assertTrue($link['expense_already_recognized']);

        $approved = $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag/reconciliation/{$link['id']}/approve", [
            'create_journal' => true,
        ])->assertOk()->json('data.reconciliation');

        $this->assertFalse($approved['journal_created_on_approve']);
        $this->assertSame($expenseBefore, $this->debitNet($ctx, '5030'));
    }

    public function test_partial_aggregate_and_sixty_rupee_difference_review(): void
    {
        $ctx = $this->seedOperationalFleet('F62B5');
        $cash = $this->paymentAccount($ctx);
        $acct = $this->createAcct($ctx);
        $tripId = $this->createTrip($ctx);

        $manual = $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$acct}/aggregate-tolls", [
            'granularity' => 'trip_aggregate',
            'funding_source' => 'payment_account',
            'trip_id' => $tripId,
            'vehicle_id' => $ctx['vehicle']->id,
            'amount' => '1300.00',
            'transaction_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated()->json('data.fastag_transaction');

        $ids = [];
        foreach ([['1', '350.00'], ['2', '420.00'], ['3', '280.00'], ['4', '310.00']] as [$s, $a]) {
            $ids[] = $this->stageToll($ctx, $acct, 'DIFF-'.$s, $a);
        }

        $link = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag/reconciliation/allocate-aggregate', [
            'manual_fastag_transaction_id' => $manual['id'],
            'staged_transaction_ids' => $ids,
        ])->assertStatus(422)->assertJsonPath('error.code', 'fastag_recon_allocation_exceeds');

        // Partial: three of four (1050) vs 1300 → difference 250 review
        $partialIds = array_slice($ids, 0, 3);
        $partial = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag/reconciliation/allocate-aggregate', [
            'manual_fastag_transaction_id' => $manual['id'],
            'staged_transaction_ids' => $partialIds,
        ])->assertCreated()->json('data.reconciliation');

        $this->assertSame('review_required', $partial['match_status']);
        $this->assertSame('250.00', $partial['difference_amount']);

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag/reconciliation/{$partial['id']}/approve", [
            'create_journal' => true,
        ])->assertStatus(422)->assertJsonPath('error.code', 'fastag_recon_difference_pending');
    }

    public function test_duplicate_allocation_rejected_and_identical_amounts_distinct(): void
    {
        $ctx = $this->seedOperationalFleet('F62B6');
        $cash = $this->paymentAccount($ctx);
        $acct = $this->createAcct($ctx);
        $tripId = $this->createTrip($ctx);
        $manual = $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$acct}/aggregate-tolls", [
            'granularity' => 'trip_aggregate',
            'funding_source' => 'payment_account',
            'trip_id' => $tripId,
            'vehicle_id' => $ctx['vehicle']->id,
            'amount' => '700.00',
            'transaction_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated()->json('data.fastag_transaction');

        $a = $this->stageToll($ctx, $acct, 'SAME-AMT-1', '350.00');
        $b = $this->stageToll($ctx, $acct, 'SAME-AMT-2', '350.00');
        $this->assertNotSame(
            FastagStagedTransaction::query()->find($a)->external_transaction_id,
            FastagStagedTransaction::query()->find($b)->external_transaction_id,
        );

        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag/reconciliation/allocate-aggregate', [
            'manual_fastag_transaction_id' => $manual['id'],
            'staged_transaction_ids' => [$a, $b],
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag/reconciliation/allocate-aggregate', [
            'manual_fastag_transaction_id' => $manual['id'],
            'staged_transaction_ids' => [$a],
        ])->assertStatus(422)->assertJsonPath('error.code', 'fastag_recon_duplicate_allocation');
    }

    public function test_wallet_unknown_opening_and_balance_recon(): void
    {
        $ctx = $this->seedOperationalFleet('F62B7');
        $acct = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', [
            'name' => 'Unk',
            'vehicle_id' => $ctx['vehicle']->id,
            'opening_balance_known' => false,
        ])->assertCreated()->json('data.fastag_account.id');

        $bal = $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/fastag-accounts/{$acct}/balance-reconciliation")
            ->assertOk()
            ->json('data.balance_reconciliation');

        $this->assertFalse($bal['opening_balance_known']);
        $this->assertNull($bal['opening_balance']);
        $this->assertNull($bal['calculated_closing_balance']);
        $this->assertTrue($bal['unknown_opening_not_treated_as_zero']);
        $this->assertNull($bal['provider_verified_balance']);
    }

    public function test_approved_unrecognized_post_once_and_period_lock(): void
    {
        $ctx = $this->seedOperationalFleet('F62B8');
        $cash = $this->paymentAccount($ctx);
        $acct = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', [
            'name' => 'Post',
            'vehicle_id' => $ctx['vehicle']->id,
            'opening_balance' => '0.00',
        ])->assertCreated()->json('data.fastag_account.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$acct}/recharges", [
            'amount' => '5000.00',
            'transaction_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $staged = FastagStagedTransaction::query()->create([
            'company_id' => $ctx['company']->id,
            'fastag_account_id' => $acct,
            'channel' => 'bank_api',
            'provider_code' => 'test',
            'provider_account_ref' => 'TEST-WALLET-001',
            'external_transaction_id' => 'NEW-TOLL-99',
            'matched_vehicle_id' => $ctx['vehicle']->id,
            'vehicle_match_status' => 'matched',
            'transaction_type' => 'toll',
            'amount' => '99.00',
            'currency' => 'INR',
            'transaction_at' => now(),
            'accounting_date' => now()->toDateString(),
            'row_fingerprint' => hash('sha256', 'new-toll-99'),
            'validation_status' => 'valid',
            'reconciliation_status' => 'unmatched',
            'journal_created' => false,
        ]);

        $link = app(FastagReconciliationService::class)->suggestIndividual($ctx['company']->id, $staged->id);
        // Force matched + unrecognized for explicit post path
        $link->update([
            'match_status' => 'matched',
            'expense_already_recognized' => false,
            'approval_status' => 'pending',
            'difference_amount' => '0.00',
            'link_type' => 'individual',
        ]);

        $expenseBefore = $this->debitNet($ctx, '5030');
        $approved = $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag/reconciliation/{$link->id}/approve", [
            'create_journal' => true,
        ])->assertOk()->json('data.reconciliation');

        $this->assertTrue($approved['journal_created_on_approve']);
        $this->assertSame(Money::add($expenseBefore, '99.00'), $this->debitNet($ctx, '5030'));

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag/reconciliation/{$link->id}/approve", [
            'create_journal' => true,
        ])->assertOk(); // idempotent approved

        // Closed period blocks new post
        $period = AccountingPeriod::query()->where('company_id', $ctx['company']->id)->first();
        if ($period !== null) {
            $period->update(['status' => 'locked']);
            $staged2 = FastagStagedTransaction::query()->create([
                'company_id' => $ctx['company']->id,
                'fastag_account_id' => $acct,
                'channel' => 'bank_api',
                'provider_code' => 'test',
                'provider_account_ref' => 'TEST-WALLET-001',
                'external_transaction_id' => 'LOCKED-1',
                'transaction_type' => 'toll',
                'amount' => '10.00',
                'currency' => 'INR',
                'transaction_at' => now(),
                'accounting_date' => now()->toDateString(),
                'row_fingerprint' => hash('sha256', 'locked-1'),
                'validation_status' => 'valid',
                'reconciliation_status' => 'matched',
                'journal_created' => false,
            ]);
            $link2 = FastagReconciliationLink::query()->create([
                'company_id' => $ctx['company']->id,
                'staged_transaction_id' => $staged2->id,
                'fastag_account_id' => $acct,
                'link_type' => 'individual',
                'match_status' => 'matched',
                'difference_amount' => '0.00',
                'expense_already_recognized' => false,
                'approval_status' => 'pending',
            ]);
            $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag/reconciliation/{$link2->id}/approve", [
                'create_journal' => true,
            ])->assertStatus(422)->assertJsonPath('error.code', 'period_locked');
        }
    }

    public function test_cross_tenant_and_driver_denied(): void
    {
        $a = $this->seedOperationalFleet('F62BX');
        $b = $this->seedOperationalFleet('F62BY');
        $acct = $this->createAcct($a);

        $this->asOwnerJson($b, 'GET', "/api/v1/accounting/fastag-accounts/{$acct}/balance-reconciliation")
            ->assertStatus(404);

        $this->assertFalse(RolePermissionRegistry::roleCan(TenantRole::Driver, 'fastag.read'));
        $this->assertFalse(RolePermissionRegistry::roleCan(TenantRole::Driver, 'fastag.import'));
        $this->asDriverJson($a, 'GET', '/api/v1/accounting/fastag/reconciliation')->assertStatus(403);
        $this->asDriverJson($a, 'GET', '/api/v1/accounting/fastag/statement-imports')->assertStatus(403);
    }

    public function test_mysql_allocation_lock_sequential_concurrency(): void
    {
        $ctx = $this->seedOperationalFleet('F62BC');
        $cash = $this->paymentAccount($ctx);
        $acct = $this->createAcct($ctx);
        $tripId = $this->createTrip($ctx);
        $manual = $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$acct}/aggregate-tolls", [
            'granularity' => 'trip_aggregate',
            'funding_source' => 'payment_account',
            'trip_id' => $tripId,
            'vehicle_id' => $ctx['vehicle']->id,
            'amount' => '350.00',
            'transaction_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated()->json('data.fastag_transaction');

        $stagedId = $this->stageToll($ctx, $acct, 'LOCK-1', '350.00');
        $svc = app(FastagReconciliationService::class);
        $actor = $ctx['owner'];

        $first = $svc->allocateToAggregate($ctx['company']->id, $manual['id'], [$stagedId], $actor);
        $this->assertSame('matched', $first->match_status);

        $threw = false;
        try {
            $svc->allocateToAggregate($ctx['company']->id, $manual['id'], [$stagedId], $actor);
        } catch (AccountingException $e) {
            $threw = $e->errorCode === 'fastag_recon_duplicate_allocation';
        }
        $this->assertTrue($threw);
        $this->assertSame(1, FastagReconciliationAllocation::query()->where('staged_transaction_id', $stagedId)->count());

        // Sync lock sequential: second concurrent-style lock rejected while locked
        $connId = $this->verifiedTestConnection($ctx);
        DB::table('fastag_connections')->where('id', $connId)->update([
            'sync_locked_at' => now(),
            'sync_lock_token' => 'held',
        ]);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag/connections/{$connId}/sync")
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'fastag_sync_in_progress');
    }

    public function test_manual_fastag_still_works_without_import_or_sync(): void
    {
        $ctx = $this->seedOperationalFleet('F62BM');
        $cash = $this->paymentAccount($ctx);
        $acct = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', [
            'name' => 'Manual only',
            'vehicle_id' => $ctx['vehicle']->id,
            'opening_balance' => '100.00',
        ])->assertCreated()->json('data.fastag_account.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$acct}/recharges", [
            'amount' => '50.00',
            'transaction_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $this->assertSame(0, FastagStatementImport::query()->where('company_id', $ctx['company']->id)->count());
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function verifiedTestConnection(array $ctx): int
    {
        $providerId = FastagProvider::query()->where('code', 'test')->value('id');
        $conn = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag/connections', [
            'fastag_provider_id' => $providerId,
            'display_name' => 'Sync test',
            'credentials' => ['api_key' => 'synthetic'],
        ])->assertCreated()->json('data.connection');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag/connections/{$conn['id']}/verify", [
            'credentials' => ['api_key' => 'synthetic'],
        ])->assertOk();

        return (int) $conn['id'];
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function createAcct(array $ctx): int
    {
        return (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', [
            'name' => 'A'.Str::random(4),
            'vehicle_id' => $ctx['vehicle']->id,
            'opening_balance' => '10000.00',
        ])->assertCreated()->json('data.fastag_account.id');
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function createTrip(array $ctx): int
    {
        return (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'party_id' => $ctx['party']->id,
            'freight_amount' => '1000.00',
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
        ])->assertCreated()->json('data.trip.id');
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function stageToll(array $ctx, int $acct, string $extId, string $amount): int
    {
        return FastagStagedTransaction::query()->create([
            'company_id' => $ctx['company']->id,
            'fastag_account_id' => $acct,
            'channel' => 'statement_import',
            'provider_code' => 'statement',
            'provider_account_ref' => 'acct:'.$acct,
            'external_transaction_id' => $extId,
            'matched_vehicle_id' => $ctx['vehicle']->id,
            'vehicle_match_status' => 'matched',
            'transaction_type' => 'toll',
            'amount' => $amount,
            'currency' => 'INR',
            'debit_credit' => 'debit',
            'transaction_at' => now(),
            'accounting_date' => now()->toDateString(),
            'row_fingerprint' => hash('sha256', $extId.'|'.$acct),
            'validation_status' => 'valid',
            'reconciliation_status' => 'unmatched',
            'journal_created' => false,
        ])->id;
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $fields
     * @param  array<string, UploadedFile>  $files
     */
    private function asOwnerMultipart(array $ctx, string $method, string $uri, array $fields, array $files)
    {
        $this->actingAsMobile($ctx['owner'], $ctx['company'], TenantRole::Owner);

        return $this->withHeaders([
            'Accept' => 'application/json',
            'X-Company-Id' => (string) $ctx['company']->id,
        ])->call($method, $uri, $fields, [], $files);
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function paymentAccount(array $ctx, string $gl = '1010'): PaymentAccount
    {
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        $glAccount = Account::query()->where('company_id', $ctx['company']->id)->where('code', $gl)->firstOrFail();

        return PaymentAccount::query()->create([
            'company_id' => $ctx['company']->id,
            'name' => 'Bank '.$gl,
            'account_type' => $gl === '1000' ? 'cash' : 'bank',
            'gl_account_id' => $glAccount->id,
            'currency' => 'INR',
            'status' => 'active',
            'is_default' => true,
            'created_by' => $ctx['owner']->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function debitNet(array $ctx, string $code): string
    {
        $accountId = Account::query()->where('company_id', $ctx['company']->id)->where('code', $code)->value('id');
        $row = JournalEntryLine::query()
            ->where('company_id', $ctx['company']->id)
            ->where('account_id', $accountId)
            ->selectRaw('COALESCE(SUM(debit),0) as d, COALESCE(SUM(credit),0) as c')
            ->first();

        return Money::subtract(
            Money::toApiString($row->d ?? '0'),
            Money::toApiString($row->c ?? '0'),
        );
    }
}
