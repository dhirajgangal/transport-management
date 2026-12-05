<?php

namespace Tests\Feature\Accounting;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Accounting\Models\ReportExport;
use App\Domain\Accounting\Services\ChartOfAccountsSeeder;
use App\Domain\Parties\Models\Party;
use App\Domain\SaaS\Services\FeatureCatalogService;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class LedgerCompletionTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_partial_receipt_allocation_reversal_statement_export_and_wallet_close(): void
    {
        app(FeatureCatalogService::class)->seedDefaults();
        $ctx = $this->seedOperationalFleet('LEDG');
        $party = Party::query()->create([
            'company_id' => $ctx['company']->id, 'name' => 'Ledger Party', 'opening_balance' => '1000.00',
            'opening_balance_type' => 'receivable', 'opening_balance_date' => '2026-11-01',
        ]);
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        app(ChartOfAccountsSeeder::class)->seedForCompany($ctx['company']->id);
        $bank = PaymentAccount::query()->create([
            'company_id' => $ctx['company']->id, 'name' => 'Ledger bank', 'account_type' => 'bank', 'currency' => 'INR', 'status' => 'active',
            'gl_account_id' => Account::query()->where('company_id', $ctx['company']->id)->where('code', '1010')->firstOrFail()->id,
            'created_by' => $ctx['owner']->id,
        ]);

        $openKey = (string) Str::uuid();
        foreach ([1, 2] as $ignored) {
            $this->withHeader('Idempotency-Key', $openKey);
            $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/parties/{$party->id}/opening-balance/post", ['client_uuid' => $openKey])->assertCreated();
        }
        $receivable = $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/parties/{$party->id}/receivables")->assertOk()->json('data.receivables');
        $this->assertCount(1, $receivable);

        $receipt = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/party-receipts', [
            'party_id' => $party->id, 'payment_account_id' => $bank->id, 'receipt_date' => '2026-11-05',
            'amount' => '600.00', 'client_uuid' => (string) Str::uuid(),
        ])->assertCreated()->json('data.party_receipt.id');

        $allocation = ['receivable_id' => $receivable[0]['id'], 'amount' => '400.00', 'client_uuid' => (string) Str::uuid()];
        foreach ([1, 2] as $ignored) {
            $this->withHeader('Idempotency-Key', $allocation['client_uuid']);
            $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/party-receipts/{$receipt}/allocate", $allocation)->assertOk();
        }
        $ageing = $this->asOwnerJson($ctx, 'GET', '/api/v1/accounting/reports/receivable-ageing')->assertOk()->json('data.receivables_report');
        $this->assertSame('600.00', $ageing['total_outstanding']);
        $this->assertSame('Ledger Party', $ageing['items'][0]['party_name']);
        $this->assertSame('200.00', $this->asOwnerJson($ctx, 'GET', '/api/v1/accounting/reports/unallocated')->json('data.unallocated.party_receipts.0.unallocated_amount'));

        $list = $this->asOwnerJson($ctx, 'GET', '/api/v1/accounting/party-receipts?q=Ledger&from=2026-11-05&per_page=1')->assertOk();
        $this->assertSame('Ledger Party', $list->json('data.party_receipts.0.party_name'));
        $this->assertFalse($list->json('data.has_more'));
        $this->assertSame([], $this->asOwnerJson($ctx, 'GET', '/api/v1/accounting/party-receipts?to=2026-11-04')->json('data.party_receipts'));

        $statement = $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/payment-accounts/{$bank->id}/statement?from=2026-11-06")->json('data.statement');
        $this->assertSame('600.00', $statement['opening_balance']);
        $this->assertSame('600.00', $statement['closing_balance']);

        foreach (['xlsx', 'pdf'] as $format) {
            foreach (['party_ledger' => $party->id, 'payment_account_statement' => $bank->id] as $type => $id) {
                $this->asOwnerJson($ctx, 'POST', '/api/v1/report-exports', ['report_type' => $type, 'format' => $format, 'scope_id' => $id, 'locale' => 'gu'])
                    ->assertCreated()->assertJsonPath('data.report_export.status', 'ready');
            }
        }

        $journals = JournalEntry::query()->where('company_id', $ctx['company']->id)->count();
        $reverse = ['reason' => 'Entered twice', 'client_uuid' => (string) Str::uuid()];
        foreach ([1, 2] as $ignored) {
            $this->withHeader('Idempotency-Key', $reverse['client_uuid']);
            $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/party-receipts/{$receipt}/reverse", $reverse)->assertOk();
        }
        // One reversal of the receipt journal and one of the allocation journal; originals are kept.
        $this->assertSame($journals + 2, JournalEntry::query()->where('company_id', $ctx['company']->id)->count());
        $this->assertSame('1000.00', $this->asOwnerJson($ctx, 'GET', '/api/v1/accounting/reports/receivables')->json('data.receivables_report.total_outstanding'));
        $this->flushHeaders();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/party-receipts/{$receipt}/reverse", ['reason' => 'Again', 'client_uuid' => (string) Str::uuid()])
            ->assertStatus(422)->assertJsonPath('error.code', 'already_reversed');

        $wallet = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', ['name' => 'W', 'vehicle_id' => $ctx['vehicle']->id])->assertCreated()->json('data.fastag_account.id');
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/accounting/fastag-accounts/{$wallet}", ['name' => 'Renamed', 'status' => 'closed', 'opening_balance' => '9.00'])
            ->assertOk()->assertJsonPath('data.fastag_account.status', 'closed')->assertJsonPath('data.fastag_account.name', 'Renamed');
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$wallet}/toll-transactions", ['amount' => '10.00', 'transaction_date' => '2026-11-05'])
            ->assertStatus(422)->assertJsonPath('error.code', 'fastag_account_closed');
    }

    public function test_party_credit_due_dates_partial_payment_overdue_and_brought_forward_balance(): void
    {
        $this->travelTo('2026-12-04 06:00:00');
        app(FeatureCatalogService::class)->seedDefaults();
        $ctx = $this->seedOperationalFleet('CRED');
        $party = Party::query()->create([
            'company_id' => $ctx['company']->id, 'name' => 'Credit Party', 'opening_balance' => '1000.00',
            'opening_balance_type' => 'receivable', 'opening_balance_date' => '2026-10-01', 'payment_terms_days' => 30,
        ]);
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        app(ChartOfAccountsSeeder::class)->seedForCompany($ctx['company']->id);
        $bank = PaymentAccount::query()->create([
            'company_id' => $ctx['company']->id, 'name' => 'Credit bank', 'account_type' => 'bank', 'currency' => 'INR', 'status' => 'active',
            'gl_account_id' => Account::query()->where('company_id', $ctx['company']->id)->where('code', '1010')->firstOrFail()->id,
            'created_by' => $ctx['owner']->id,
        ]);

        $key = (string) Str::uuid();
        $this->withHeader('Idempotency-Key', $key);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/parties/{$party->id}/opening-balance/post", ['client_uuid' => $key, 'due_date' => '2026-10-31'])->assertCreated();
        $receivable = $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/parties/{$party->id}/receivables")->assertOk()->json('data.receivables.0');
        $this->assertSame('2026-10-31', $receivable['due_date']);
        $this->assertSame(34, $receivable['days_overdue']);

        $receipt = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/party-receipts', [
            'party_id' => $party->id, 'payment_account_id' => $bank->id, 'receipt_date' => '2026-11-05',
            'amount' => '400.00', 'client_uuid' => (string) Str::uuid(),
        ])->assertCreated()->json('data.party_receipt.id');
        $allocate = (string) Str::uuid();
        $this->withHeader('Idempotency-Key', $allocate);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/party-receipts/{$receipt}/allocate", ['receivable_id' => $receivable['id'], 'amount' => '400.00', 'client_uuid' => $allocate])->assertOk();

        $outstanding = $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/parties/{$party->id}/outstanding")->assertOk()->json('data.outstanding');
        $this->assertSame('600.00', $outstanding['overdue_total']);
        $this->assertSame('0.00', $outstanding['missing_due_date_total']);
        $this->assertSame('600.00', $this->asOwnerJson($ctx, 'GET', '/api/v1/accounting/reports/receivable-ageing')->json('data.receivables_report.overdue_total'));
        $this->assertSame('0.00', $this->asOwnerJson($ctx, 'GET', '/api/v1/accounting/reports/receivable-ageing?as_of=2026-10-31')->json('data.receivables_report.overdue_total'));

        $statement = $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/parties/{$party->id}/ledger?from=2026-11-01")->assertOk()->json('data.ledger');
        $this->assertSame('1000.00', $statement['opening_balance']);
        $this->assertSame('600.00', $statement['closing_balance']);
        $this->assertCount(1, $statement['lines']);

        // Same-day lines keep posting order past RCPT-9, and each running balance follows it.
        for ($i = 1; $i <= 11; $i++) {
            $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/party-receipts', [
                'party_id' => $party->id, 'payment_account_id' => $bank->id, 'receipt_date' => '2026-11-06',
                'amount' => $i.'.00', 'client_uuid' => (string) Str::uuid(),
            ])->assertCreated();
        }
        $lines = $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/parties/{$party->id}/ledger?from=2026-11-06")->assertOk()->json('data.ledger.lines');
        $this->assertSame(array_map(fn (int $i): string => $i.'.00', range(1, 11)), array_column($lines, 'credit'));
        $this->assertSame(['599.00', '597.00'], [$lines[0]['running_balance'], $lines[1]['running_balance']]);
        $this->assertSame('534.00', $lines[10]['running_balance']);
        $this->assertArrayNotHasKey('sequence', $lines[0]);
    }

    public function test_payment_accounts_accept_only_matching_cash_or_bank_ledgers(): void
    {
        app(FeatureCatalogService::class)->seedDefaults();
        $ctx = $this->seedOperationalFleet('PAYGL');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        app(ChartOfAccountsSeeder::class)->seedForCompany($ctx['company']->id);
        $gl = fn (string $code) => Account::query()->where('company_id', $ctx['company']->id)->where('code', $code)->firstOrFail()->id;
        $create = fn (string $type, int $account) => $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/payment-accounts', ['name' => 'Acc '.Str::random(8), 'account_type' => $type, 'gl_account_id' => $account]);

        $create('cash', $gl('1000'))->assertCreated();
        $create('bank', $gl('1010'))->assertCreated();
        // Receivables, FASTag, Cash Credit and a mismatched type are all refused.
        foreach ([['bank', '1100'], ['bank', '1300'], ['bank', '2510'], ['cash', '1010'], ['bank', '1000']] as [$type, $code]) {
            $create($type, $gl($code))->assertStatus(422)->assertJsonPath('error.code', 'ineligible_ledger_account');
        }
        // A custom account is eligible by its classification, whatever it is called.
        $account = ['code' => '1020', 'name' => 'Drawer', 'classification' => 'asset', 'normal_balance' => 'debit', 'cash_kind' => 'petty_cash'];
        $petty = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/accounts', $account)->assertCreated()->json('data.account.id');
        $create('cash', $petty)->assertCreated();
        $named = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/accounts', ['code' => '1030', 'name' => 'Petty Cash', 'cash_kind' => null] + $account)->assertCreated()->json('data.account.id');
        $create('cash', $named)->assertStatus(422);
        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/accounts', ['code' => '2900', 'classification' => 'liability', 'normal_balance' => 'credit'] + $account)->assertStatus(422);
    }

    public function test_fastag_export_translates_transaction_types(): void
    {
        app(FeatureCatalogService::class)->seedDefaults();
        $ctx = $this->seedOperationalFleet('FTLANG');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        app(ChartOfAccountsSeeder::class)->seedForCompany($ctx['company']->id);
        $bank = PaymentAccount::query()->create([
            'company_id' => $ctx['company']->id, 'name' => 'Tag bank', 'account_type' => 'bank', 'currency' => 'INR', 'status' => 'active',
            'gl_account_id' => Account::query()->where('company_id', $ctx['company']->id)->where('code', '1010')->firstOrFail()->id,
            'created_by' => $ctx['owner']->id,
        ]);
        $wallet = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', ['name' => 'Tag', 'wallet_scope' => 'shared', 'opening_balance' => '100.00'])
            ->assertCreated()->json('data.fastag_account.id');
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$wallet}/recharges", [
            'amount' => '50.00', 'transaction_date' => '2026-11-05', 'payment_account_id' => $bank->id, 'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();

        foreach (['en' => 'Recharge', 'hi' => 'रीचार्ज', 'gu' => 'રિચાર્જ'] as $locale => $word) {
            $export = $this->asOwnerJson($ctx, 'POST', '/api/v1/report-exports', ['report_type' => 'fastag_statement', 'format' => 'xlsx', 'scope_id' => $wallet, 'locale' => $locale])
                ->assertCreated()->json('data.report_export');
            $path = Storage::disk('local')->path(ReportExport::withoutGlobalScopes()->findOrFail($export['id'])->storage_path);
            $sheet = IOFactory::load($path)->getActiveSheet()->toArray(null, true, false);
            $this->assertSame($word, $sheet[1][1]);
        }
    }
}
