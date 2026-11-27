<?php

namespace Tests\Feature\Accounting;

use App\Domain\Accounting\Enums\AccountingPeriodStatus;
use App\Domain\Accounting\Enums\JournalEntryStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Accounting\Models\JournalEntryLine;
use App\Domain\Accounting\Services\AccountingPeriodService;
use App\Domain\Accounting\Services\ChartOfAccountsSeeder;
use App\Domain\Accounting\Services\JournalPoster;
use App\Domain\Accounting\Services\OpeningBalancePoster;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * Phase 4A engine fixtures — anonymized amounts, not customer books.
 */
class AccountingFoundationTest extends TestCase
{
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_coa_seed_is_idempotent_and_company_scoped(): void
    {
        $a = $this->createTenantWithRoles('A4');
        $b = $this->createTenantWithRoles('B4');

        app(TenantContext::class)->set($a['company']->id, null, TenantRole::Owner->value);
        $first = app(ChartOfAccountsSeeder::class)->seedForCompany($a['company']->id, $a['owner']);
        $second = app(ChartOfAccountsSeeder::class)->seedForCompany($a['company']->id, $a['owner']);

        $this->assertSame(0, $second['created']);
        $this->assertGreaterThan(0, $first['existing'] + $first['created']);

        app(TenantContext::class)->set($a['company']->id, null, TenantRole::Owner->value);
        $countA = Account::query()->count();
        app(TenantContext::class)->set($b['company']->id, null, TenantRole::Owner->value);
        $countB = Account::query()->count();

        $this->assertSame($countA, $countB);
        $this->assertTrue(Account::query()->where('code', '1000')->exists());
    }

    public function test_cases_a_through_e_diesel_pump_and_driver_advance_cycle(): void
    {
        $ctx = $this->createTenantWithRoles('JE');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        $poster = app(JournalPoster::class);
        $date = now()->toDateString();

        // Case A — credit diesel purchase 8,200
        $a = $poster->post([
            'company_id' => $ctx['company']->id,
            'accounting_date' => $date,
            'source_type' => 'diesel_purchase',
            'source_id' => 'fixture-diesel-1',
            'description' => 'Case A diesel',
            'lines' => [
                ['account_code' => '5000', 'debit' => '8200.00'],
                ['account_code' => '2000', 'credit' => '8200.00'],
            ],
        ], $ctx['owner']);
        $this->assertSame('8200.00', Money::toApiString($a->total_debit));

        // Case B — pump payment 5,000 (no new diesel expense)
        $b = $poster->post([
            'company_id' => $ctx['company']->id,
            'accounting_date' => $date,
            'source_type' => 'pump_payment',
            'source_id' => 'fixture-pump-pay-1',
            'lines' => [
                ['account_code' => '2000', 'debit' => '5000.00'],
                ['account_code' => '1000', 'credit' => '5000.00'],
            ],
        ], $ctx['owner']);
        $this->assertSame('5000.00', Money::toApiString($b->total_debit));

        // Liability remaining = credits − debits.
        $pumpPayable = $this->accountCreditBalance($ctx['company']->id, '2000');
        $this->assertSame('3200.00', $pumpPayable);
        $dieselExpense = $this->accountDebitBalance($ctx['company']->id, '5000');
        $this->assertSame('8200.00', $dieselExpense);

        // Case C — driver advance 10,000
        $poster->post([
            'company_id' => $ctx['company']->id,
            'accounting_date' => $date,
            'source_type' => 'driver_advance',
            'source_id' => 'fixture-adv-1',
            'lines' => [
                ['account_code' => '1200', 'debit' => '10000.00'],
                ['account_code' => '1000', 'credit' => '10000.00'],
            ],
        ], $ctx['owner']);

        // Case D — actual expense settle 6,000
        $poster->post([
            'company_id' => $ctx['company']->id,
            'accounting_date' => $date,
            'source_type' => 'driver_advance_settle',
            'source_id' => 'fixture-adv-1-settle',
            'lines' => [
                ['account_code' => '5400', 'debit' => '6000.00'],
                ['account_code' => '1200', 'credit' => '6000.00'],
            ],
        ], $ctx['owner']);

        // Case E — unused advance returned 4,000
        $poster->post([
            'company_id' => $ctx['company']->id,
            'accounting_date' => $date,
            'source_type' => 'driver_advance_return',
            'source_id' => 'fixture-adv-1-return',
            'lines' => [
                ['account_code' => '1000', 'debit' => '4000.00'],
                ['account_code' => '1200', 'credit' => '4000.00'],
            ],
        ], $ctx['owner']);

        $this->assertSame('0.00', $this->accountDebitBalance($ctx['company']->id, '1200'));
        $this->assertSame('6000.00', $this->accountDebitBalance($ctx['company']->id, '5400'));
    }

    public function test_unbalanced_and_duplicate_source_and_reversal(): void
    {
        $ctx = $this->createTenantWithRoles('UB');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        $poster = app(JournalPoster::class);
        $date = now()->toDateString();

        try {
            $poster->post([
                'company_id' => $ctx['company']->id,
                'accounting_date' => $date,
                'source_type' => 'test_unbalanced',
                'source_id' => '1',
                'lines' => [
                    ['account_code' => '5000', 'debit' => '100.00'],
                    ['account_code' => '1000', 'credit' => '50.00'],
                ],
            ], $ctx['owner']);
            $this->fail('Expected unbalanced rejection');
        } catch (AccountingException $e) {
            $this->assertSame('journal_unbalanced', $e->errorCode);
        }

        $this->assertSame(0, JournalEntry::query()->where('source_type', 'test_unbalanced')->count());

        $entry = $poster->post([
            'company_id' => $ctx['company']->id,
            'accounting_date' => $date,
            'source_type' => 'test_dup',
            'source_id' => 'dup-1',
            'lines' => [
                ['account_code' => '5000', 'debit' => '100.00'],
                ['account_code' => '1000', 'credit' => '100.00'],
            ],
        ], $ctx['owner']);

        $replay = $poster->post([
            'company_id' => $ctx['company']->id,
            'accounting_date' => $date,
            'source_type' => 'test_dup',
            'source_id' => 'dup-1',
            'lines' => [
                ['account_code' => '5000', 'debit' => '100.00'],
                ['account_code' => '1000', 'credit' => '100.00'],
            ],
        ], $ctx['owner']);
        $this->assertSame($entry->id, $replay->id);

        try {
            $poster->post([
                'company_id' => $ctx['company']->id,
                'accounting_date' => $date,
                'source_type' => 'test_dup',
                'source_id' => 'dup-1',
                'lines' => [
                    ['account_code' => '5000', 'debit' => '200.00'],
                    ['account_code' => '1000', 'credit' => '200.00'],
                ],
            ], $ctx['owner']);
            $this->fail('Expected conflict');
        } catch (AccountingException $e) {
            $this->assertSame('source_posting_conflict', $e->errorCode);
        }

        // Case F — reversal
        $this->actingAsMobile($ctx['owner'], $ctx['company'], TenantRole::Owner);
        $reversal = $this->withHeaders(['X-Company-Id' => (string) $ctx['company']->id])
            ->postJson("/api/v1/accounting/journal-entries/{$entry->id}/reverse", [
                'reason' => 'Fixture correction',
            ])
            ->assertCreated()
            ->json('data.journal_entry');

        $original = JournalEntry::query()->findOrFail($entry->id);
        $this->assertSame(JournalEntryStatus::Reversed, $original->status);
        $this->assertSame('100.00', Money::toApiString($original->total_debit));
        $this->assertSame($entry->id, $reversal['reverses_journal_entry_id']);

        $this->actingAsMobile($ctx['owner'], $ctx['company'], TenantRole::Owner);
        $this->withHeaders(['X-Company-Id' => (string) $ctx['company']->id])
            ->postJson("/api/v1/accounting/journal-entries/{$entry->id}/reverse", [
                'reason' => 'again',
            ])
            ->assertStatus(422);
    }

    public function test_closed_period_blocks_posting(): void
    {
        $ctx = $this->createTenantWithRoles('LP');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        $date = now()->toDateString();

        $period = app(AccountingPeriodService::class)
            ->ensureMonthlyPeriod($ctx['company']->id, $date, $ctx['owner']);
        $period->forceFill([
            'status' => AccountingPeriodStatus::Locked->value,
            'locked_at' => now(),
        ])->save();

        try {
            app(JournalPoster::class)->post([
                'company_id' => $ctx['company']->id,
                'accounting_date' => $date,
                'source_type' => 'locked_test',
                'source_id' => '1',
                'lines' => [
                    ['account_code' => '5000', 'debit' => '10.00'],
                    ['account_code' => '1000', 'credit' => '10.00'],
                ],
            ], $ctx['owner']);
            $this->fail('Expected period lock');
        } catch (AccountingException $e) {
            $this->assertSame('period_locked', $e->errorCode);
        }
    }

    public function test_opening_balance_and_reconciliation_and_permissions(): void
    {
        $ctx = $this->createTenantWithRoles('OB');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);

        $entry = app(OpeningBalancePoster::class)->post([
            'company_id' => $ctx['company']->id,
            'accounting_date' => now()->toDateString(),
            'source_type' => 'opening_cash',
            'source_id' => 'cash-1',
            'account_code' => '1000',
            'amount' => '1500.00',
            'side' => 'debit',
        ], $ctx['owner']);

        $this->assertSame('1500.00', Money::toApiString($entry->total_debit));

        // Duplicate opening prevented by source uniqueness
        $replay = app(OpeningBalancePoster::class)->post([
            'company_id' => $ctx['company']->id,
            'accounting_date' => now()->toDateString(),
            'source_type' => 'opening_cash',
            'source_id' => 'cash-1',
            'account_code' => '1000',
            'amount' => '1500.00',
            'side' => 'debit',
        ], $ctx['owner']);
        $this->assertSame($entry->id, $replay->id);

        $this->actingAsMobile($ctx['owner'], $ctx['company'], TenantRole::Owner);
        $this->withHeaders(['X-Company-Id' => (string) $ctx['company']->id])
            ->getJson('/api/v1/accounting/reconciliation')
            ->assertOk()
            ->assertJsonPath('data.reconciliation.checks.debits_equal_credits', true);

        $this->actingAsMobile($ctx['driver'], $ctx['company'], TenantRole::Driver);
        $this->withHeaders(['X-Company-Id' => (string) $ctx['company']->id])
            ->getJson('/api/v1/accounting/accounts')
            ->assertForbidden();

        $other = $this->createTenantWithRoles('OX');
        $this->actingAsMobile($other['owner'], $other['company'], TenantRole::Owner);
        $this->withHeaders(['X-Company-Id' => (string) $other['company']->id])
            ->getJson('/api/v1/accounting/journal-entries/'.$entry->id)
            ->assertNotFound();
    }

    public function test_case_g_freight_source_exclusivity_guard(): void
    {
        $ctx = $this->createTenantWithRoles('FG');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);

        try {
            app(JournalPoster::class)->assertFreightSourceExclusivity([
                'trip_freight:1',
                'trip_load_freight:10',
                'trip_load_freight:11',
            ]);
            $this->fail('Expected freight exclusivity guard');
        } catch (AccountingException $e) {
            $this->assertSame('freight_source_double_count', $e->errorCode);
        }

        // Allowed: loads only — must not throw.
        app(JournalPoster::class)->assertFreightSourceExclusivity([
            'trip_load_freight:10',
            'trip_load_freight:11',
            'trip_load_freight:12',
            'trip_load_freight:13',
        ]);
    }

    public function test_payment_account_api_and_account_list(): void
    {
        $ctx = $this->createTenantWithRoles('PA');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        $cash = Account::query()->where('code', '1000')->firstOrFail();

        $this->actingAsMobile($ctx['owner'], $ctx['company'], TenantRole::Owner);
        $this->withHeaders(['X-Company-Id' => (string) $ctx['company']->id])
            ->postJson('/api/v1/accounting/payment-accounts', [
                'name' => 'Main Cash',
                'account_type' => 'cash',
                'gl_account_id' => $cash->id,
                'is_default' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.payment_account.account_type', 'cash');

        $this->actingAsMobile($ctx['owner'], $ctx['company'], TenantRole::Owner);
        $this->withHeaders(['X-Company-Id' => (string) $ctx['company']->id])
            ->getJson('/api/v1/accounting/accounts')
            ->assertOk()
            ->assertJsonStructure(['data' => ['accounts']]);
    }

    private function accountDebitBalance(int $companyId, string $code): string
    {
        [$debit, $credit] = $this->accountSums($companyId, $code);

        return Money::subtract($debit, $credit);
    }

    private function accountCreditBalance(int $companyId, string $code): string
    {
        [$debit, $credit] = $this->accountSums($companyId, $code);

        return Money::subtract($credit, $debit);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function accountSums(int $companyId, string $code): array
    {
        $accountId = Account::query()->where('company_id', $companyId)->where('code', $code)->value('id');
        $row = JournalEntryLine::query()
            ->where('company_id', $companyId)
            ->where('account_id', $accountId)
            ->selectRaw('COALESCE(SUM(debit),0) as d, COALESCE(SUM(credit),0) as c')
            ->first();

        return [
            Money::toApiString($row->d ?? '0'),
            Money::toApiString($row->c ?? '0'),
        ];
    }
}
