<?php

namespace Tests\Feature\Accounting;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Accounting\Services\ChartOfAccountsSeeder;
use App\Domain\SaaS\Services\FeatureCatalogService;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class CashLedgerClassificationTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_a_custom_asset_ledger_is_classified_once_without_touching_the_books(): void
    {
        app(FeatureCatalogService::class)->seedDefaults();
        $ctx = $this->seedOperationalFleet('CASH');
        $other = $this->seedOperationalFleet('OTHR');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        app(ChartOfAccountsSeeder::class)->seedForCompany($ctx['company']->id);
        $journals = JournalEntry::query()->count();

        $custom = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/accounts', [
            'code' => 'PC1', 'name' => 'Office float', 'classification' => 'asset', 'normal_balance' => 'debit',
        ])->assertCreated()->json('data.account.id');
        $path = "/api/v1/accounting/accounts/{$custom}/cash-kind";

        // Another company cannot see or classify it.
        $this->asOwnerJson($other, 'POST', $path, ['cash_kind' => 'petty_cash'])->assertNotFound();

        foreach ([1, 2] as $ignored) {
            $this->asOwnerJson($ctx, 'POST', $path, ['cash_kind' => 'petty_cash'])->assertOk()
                ->assertJsonPath('data.account.cash_kind', 'petty_cash');
        }
        $this->asOwnerJson($ctx, 'POST', $path, ['cash_kind' => 'bank'])
            ->assertStatus(422)->assertJsonPath('error.code', 'ineligible_ledger_account');

        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        $receivables = Account::query()->where('company_id', $ctx['company']->id)->where('code', '1100')->firstOrFail();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/accounts/{$receivables->id}/cash-kind", ['cash_kind' => 'bank'])
            ->assertStatus(422);

        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        $this->assertSame($journals, JournalEntry::query()->count());
        $this->assertNull($receivables->fresh()->cash_kind);
    }
}
