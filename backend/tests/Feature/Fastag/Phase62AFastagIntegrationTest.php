<?php

namespace Tests\Feature\Fastag;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\FastagAccount;
use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Accounting\Models\JournalEntryLine;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Accounting\Services\FastagAccountService;
use App\Domain\Fastag\Models\FastagProvider;
use App\Domain\Fastag\Models\FastagSyncRun;
use App\Domain\Fastag\Models\FastagVehicleMapping;
use App\Domain\Fastag\Reconciliation\FastagReconciliationContract;
use App\Domain\Fastag\Services\FastagWalletReconciliationService;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\SaaS\Services\FeatureCatalogService;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\RolePermissionRegistry;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class Phase62AFastagIntegrationTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        app(FeatureCatalogService::class)->seedDefaults();
    }

    public function test_manual_account_without_api_credentials_or_connection(): void
    {
        $ctx = $this->seedOperationalFleet('F62A');
        $acct = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', [
            'provider_code' => 'manual',
            'name' => 'Manual Tag',
            'vehicle_id' => $ctx['vehicle']->id,
            'wallet_scope' => 'individual',
            'opening_balance_known' => false,
        ])->assertCreated()->json('data.fastag_account');

        $this->assertNull($acct['opening_balance']);
        $this->assertFalse($acct['opening_balance_known']);
        $this->assertNull($acct['fastag_connection_id']);
        $this->assertDatabaseHas('fastag_accounts', [
            'id' => $acct['id'],
            'fastag_connection_id' => null,
        ]);
    }

    public function test_multi_bank_multi_account_shared_and_individual_wallets(): void
    {
        $ctx = $this->seedOperationalFleet('F62M');
        $v2 = Vehicle::factory()->create([
            'company_id' => $ctx['company']->id,
            'opening_odometer' => '100.0',
            'current_odometer' => '100.0',
        ]);

        $hdfcManual = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', [
            'custom_provider_name' => 'HDFC Bank FASTag',
            'provider_code' => 'custom',
            'name' => 'Shared HDFC',
            'wallet_scope' => 'shared',
            'opening_balance' => '5000.00',
            'opening_balance_known' => true,
        ])->assertCreated()->json('data.fastag_account');

        $iciciA = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', [
            'custom_provider_name' => 'ICICI',
            'name' => 'ICICI-1',
            'vehicle_id' => $ctx['vehicle']->id,
            'wallet_scope' => 'individual',
            'opening_balance' => '1000.00',
        ])->assertCreated()->json('data.fastag_account');

        $iciciB = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', [
            'custom_provider_name' => 'ICICI',
            'name' => 'ICICI-2',
            'vehicle_id' => $v2->id,
            'wallet_scope' => 'individual',
            'opening_balance' => '800.00',
        ])->assertCreated()->json('data.fastag_account');

        $this->assertSame('shared', $hdfcManual['wallet_scope']);
        $this->assertNotSame($iciciA['id'], $iciciB['id']);

        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag/vehicle-mappings', [
            'fastag_account_id' => $hdfcManual['id'],
            'vehicle_id' => $ctx['vehicle']->id,
            'external_tag_id' => 'TAG-A',
            'effective_from' => now()->subMonth()->toDateString(),
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag/vehicle-mappings', [
            'fastag_account_id' => $hdfcManual['id'],
            'vehicle_id' => $v2->id,
            'external_tag_id' => 'TAG-B',
            'effective_from' => now()->subMonth()->toDateString(),
        ])->assertCreated();

        $maps = FastagVehicleMapping::query()->where('fastag_account_id', $hdfcManual['id'])->count();
        $this->assertSame(2, $maps);
    }

    public function test_historical_tag_account_change_and_suffix_forbidden(): void
    {
        $ctx = $this->seedOperationalFleet('F62H');
        $acct1 = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', [
            'name' => 'Old',
            'vehicle_id' => $ctx['vehicle']->id,
            'opening_balance' => '100.00',
        ])->assertCreated()->json('data.fastag_account.id');
        $acct2 = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', [
            'name' => 'New',
            'vehicle_id' => $ctx['vehicle']->id,
            'opening_balance' => '100.00',
        ])->assertCreated()->json('data.fastag_account.id');

        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag/vehicle-mappings', [
            'fastag_account_id' => $acct1,
            'vehicle_id' => $ctx['vehicle']->id,
            'effective_from' => '2025-01-01',
            'external_tag_id' => 'OLD-TAG',
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag/vehicle-mappings', [
            'fastag_account_id' => $acct2,
            'vehicle_id' => $ctx['vehicle']->id,
            'effective_from' => '2026-01-01',
            'external_tag_id' => 'NEW-TAG',
        ])->assertCreated();

        $open = FastagVehicleMapping::query()
            ->where('vehicle_id', $ctx['vehicle']->id)
            ->whereNull('effective_to')
            ->count();
        $this->assertSame(1, $open);

        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag/vehicle-mappings', [
            'fastag_account_id' => $acct2,
            'vehicle_id' => $ctx['vehicle']->id,
            'effective_from' => now()->toDateString(),
            'vehicle_registration_suffix' => '4680',
        ])->assertStatus(422);
    }

    public function test_recharge_not_expense_and_individual_toll(): void
    {
        $ctx = $this->seedOperationalFleet('F62R');
        $cash = $this->paymentAccount($ctx);
        $acct = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', [
            'name' => 'Tag',
            'vehicle_id' => $ctx['vehicle']->id,
            'opening_balance' => '0.00',
        ])->assertCreated()->json('data.fastag_account.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$acct}/recharges", [
            'amount' => '2000.00',
            'transaction_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$acct}/toll-transactions", [
            'amount' => '350.00',
            'transaction_date' => now()->toDateString(),
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $stmt = $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/fastag-accounts/{$acct}/statement")
            ->assertOk()->json('data');
        $this->assertSame('1650.00', $stmt['balance']);
        $this->assertSame('350.00', $this->debitNet($ctx, '5030'));
        $this->assertSame('1650.00', $this->debitNet($ctx, '1300'));
    }

    public function test_trip_and_daily_aggregate_without_wallet_deduction(): void
    {
        $ctx = $this->seedOperationalFleet('F62G');
        $cash = $this->paymentAccount($ctx);
        $acct = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', [
            'name' => 'Book',
            'vehicle_id' => $ctx['vehicle']->id,
            'opening_balance' => '10000.00',
        ])->assertCreated()->json('data.fastag_account.id');

        $tripId = (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'party_id' => $ctx['party']->id,
            'freight_amount' => '1000.00',
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
        ])->assertCreated()->json('data.trip.id');

        $agg = $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$acct}/aggregate-tolls", [
            'granularity' => 'trip_aggregate',
            'funding_source' => 'payment_account',
            'trip_id' => $tripId,
            'vehicle_id' => $ctx['vehicle']->id,
            'amount' => '1360.00',
            'transaction_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
            // plaza optional
        ])->assertCreated()->json('data.fastag_transaction');

        $this->assertSame('trip_aggregate', $agg['granularity']);
        $this->assertSame('payment_account', $agg['funding_source']);

        $daily = $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$acct}/aggregate-tolls", [
            'granularity' => 'daily_aggregate',
            'funding_source' => 'payment_account',
            'vehicle_id' => $ctx['vehicle']->id,
            'amount' => '500.00',
            'transaction_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated()->json('data.fastag_transaction');
        $this->assertSame('daily_aggregate', $daily['granularity']);

        $stmt = $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/fastag-accounts/{$acct}/statement")
            ->assertOk()->json('data');
        // Wallet opening untouched by non-wallet aggregates.
        $this->assertSame('10000.00', $stmt['balance']);
        $this->assertSame('1860.00', $this->debitNet($ctx, '5030'));
    }

    public function test_direct_online_toll_and_unknown_opening_preserved(): void
    {
        $ctx = $this->seedOperationalFleet('F62O');
        $cash = $this->paymentAccount($ctx);
        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/online-toll-payments', [
            'vehicle_id' => $ctx['vehicle']->id,
            'payment_mode' => 'direct_online',
            'payment_date' => now()->toDateString(),
            'amount' => '220.00',
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $acct = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', [
            'name' => 'Unknown open',
            'vehicle_id' => $ctx['vehicle']->id,
            'opening_balance_known' => false,
        ])->assertCreated()->json('data.fastag_account');
        $this->assertNull($acct['opening_balance']);

        $stmt = $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/fastag-accounts/{$acct['id']}/statement")
            ->assertOk()->json('data');
        $this->assertFalse($stmt['opening_balance_known']);
        $this->assertNull($stmt['opening_balance']);
        $this->assertTrue($stmt['notes']['opening_balance_unknown']);
    }

    public function test_duplicate_source_and_refund(): void
    {
        $ctx = $this->seedOperationalFleet('F62D');
        $cash = $this->paymentAccount($ctx);
        $acct = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', [
            'name' => 'Dup',
            'vehicle_id' => $ctx['vehicle']->id,
            'opening_balance' => '0.00',
        ])->assertCreated()->json('data.fastag_account.id');

        $uuid = (string) Str::uuid();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$acct}/recharges", [
            'amount' => '1000.00',
            'transaction_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
            'client_uuid' => $uuid,
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$acct}/recharges", [
            'amount' => '1000.00',
            'transaction_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
            'client_uuid' => $uuid,
        ])->assertCreated(); // same key, same body: a replay

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$acct}/recharges", [
            'amount' => '1001.00',
            'transaction_date' => now()->toDateString(),
            'payment_account_id' => $cash->id,
            'client_uuid' => $uuid,
        ])->assertStatus(409)->assertJsonPath('error.code', 'idempotency_conflict');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$acct}/toll-transactions", [
            'amount' => '100.00',
            'transaction_date' => now()->toDateString(),
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$acct}/refunds", [
            'amount' => '100.00',
            'transaction_date' => now()->toDateString(),
            'refund_of' => 'toll',
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        $this->assertSame('0.00', $this->debitNet($ctx, '5030'));
        $this->assertSame('1000.00', $this->debitNet($ctx, '1300'));

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$acct}/refunds", [
            'amount' => '250.00',
            'transaction_date' => now()->toDateString(),
            'refund_of' => 'recharge',
            'payment_account_id' => $cash->id,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        // The wallet figures follow the 1300 ledger: a refunded recharge lowers them.
        $this->assertSame('750.00', $this->debitNet($ctx, '1300'));
        $statement = app(FastagAccountService::class)->statement($ctx['company']->id, $acct);
        $this->assertSame('-250.00', end($statement['transactions'])['signed_amount']);
        $check = app(FastagWalletReconciliationService::class)->reconcile($ctx['company']->id, $acct);
        $this->assertSame('-150.00', $check['refunds']);
    }

    public function test_manual_available_when_gps_recon_planned(): void
    {
        $ctx = $this->seedOperationalFleet('F62T');
        // Phase 6.2B promoted synthetic auto_sync; GPS reconciliation remains planned.
        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', [
            'name' => 'Manual while GPS recon planned',
            'vehicle_id' => $ctx['vehicle']->id,
            'opening_balance_known' => false,
        ])->assertCreated();

        $this->expectException(SaaSException::class);
        app(EntitlementService::class)->assertFeature($ctx['company']->id, 'fastag.gps_reconciliation');
    }

    public function test_synthetic_provider_retrieve_creates_no_journals(): void
    {
        $ctx = $this->seedOperationalFleet('F62P');
        $providerId = FastagProvider::query()->where('code', 'test')->value('id');
        $this->assertNotNull($providerId);

        // Manual still works without connection.
        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', [
            'name' => 'Still manual',
            'vehicle_id' => $ctx['vehicle']->id,
            'opening_balance' => '50.00',
        ])->assertCreated();

        $conn = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag/connections', [
            'fastag_provider_id' => $providerId,
            'display_name' => 'Test conn',
            'credentials' => ['api_key' => 'synthetic'],
        ])->assertCreated()->json('data.connection');

        $this->assertArrayNotHasKey('credential_ciphertext', $conn);
        $this->assertNotNull($conn['credential_fingerprint']);

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag/connections/{$conn['id']}/verify", [
            'credentials' => ['api_key' => 'synthetic'],
        ])->assertOk()->assertJsonPath('data.connection.status', 'verified');

        $beforeJournals = JournalEntry::query()->where('company_id', $ctx['company']->id)->count();
        $retrieved = $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag/connections/{$conn['id']}/retrieve-transactions")
            ->assertOk()
            ->json('data');

        $this->assertSame(0, $retrieved['sync_run']['journal_created_count']);
        $this->assertNotEmpty($retrieved['transactions']);
        $this->assertSame(
            $beforeJournals,
            JournalEntry::query()->where('company_id', $ctx['company']->id)->count(),
        );
        $this->assertSame(0, (int) FastagSyncRun::query()->find($retrieved['sync_run']['id'])->journal_created_count);

        $ext = $retrieved['transactions'][0]['external_transaction_id'];
        $this->assertNotEmpty($ext);

        // Live planned banks cannot connect.
        $hdfc = FastagProvider::query()->where('code', 'hdfc')->value('id');
        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag/connections', [
            'fastag_provider_id' => $hdfc,
            'display_name' => 'HDFC live',
        ])->assertStatus(422)->assertJsonPath('error.code', 'fastag_live_api_disabled');
    }

    public function test_cross_tenant_driver_denied_and_reconciliation_contract(): void
    {
        $a = $this->seedOperationalFleet('F62X');
        $b = $this->seedOperationalFleet('F62Y');
        $acct = $this->asOwnerJson($a, 'POST', '/api/v1/accounting/fastag-accounts', [
            'name' => 'A',
            'vehicle_id' => $a['vehicle']->id,
            'opening_balance' => '10.00',
        ])->assertCreated()->json('data.fastag_account.id');

        $this->asOwnerJson($b, 'GET', "/api/v1/accounting/fastag-accounts/{$acct}/statement")
            ->assertNotFound();

        $this->asDriverJson($a, 'GET', '/api/v1/accounting/fastag-accounts')
            ->assertForbidden();
        $this->assertFalse(RolePermissionRegistry::roleCan(TenantRole::Driver, 'fastag.read'));

        $contract = $this->asOwnerJson($a, 'GET', '/api/v1/accounting/fastag/reconciliation-contract')
            ->assertOk()
            ->json('data.reconciliation');
        $this->assertFalse($contract['auto_reconcile_enabled']);
        $this->assertTrue($contract['equal_amount_alone_insufficient']);
        $this->assertSame(FastagReconciliationContract::rules()['phase'], $contract['phase']);
    }

    public function test_link_existing_account_compatible_with_new_columns(): void
    {
        $ctx = $this->seedOperationalFleet('F62C');
        $acct = FastagAccount::query()->create([
            'company_id' => $ctx['company']->id,
            'vehicle_id' => $ctx['vehicle']->id,
            'provider_name' => 'Legacy',
            'name' => 'Legacy acct',
            'status' => 'active',
            'opening_balance' => '123.00',
            'opening_balance_known' => true,
            'wallet_scope' => 'individual',
        ]);
        $this->assertInstanceOf(FastagAccount::class, $acct->fresh());
        $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/fastag-accounts/{$acct->id}/statement")
            ->assertOk()
            ->assertJsonPath('data.opening_balance_known', true);
    }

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
