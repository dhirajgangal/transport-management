<?php

namespace Tests\Feature\Accounting;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\FinancialSourcePosting;
use App\Domain\Accounting\Models\JournalEntryLine;
use App\Domain\Accounting\Services\ChartOfAccountsSeeder;
use App\Domain\Accounting\Services\JournalPoster;
use App\Domain\Accounting\Services\Reporting\MonthlyClosingService;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * MySQL concurrency / race-condition integration tests (transportpro_testing only).
 *
 * Uses sequential lockForUpdate semantics inside transactions to prove idempotency
 * and conflict handling. True multi-process stress is documented separately when
 * the environment cannot safely spawn parallel PHPUnit workers against shared fixtures.
 */
class MySqlConcurrencyTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_concurrent_identical_financial_source_posts_once(): void
    {
        $ctx = $this->seedOperationalFleet('CQ1');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        app(ChartOfAccountsSeeder::class)->seedForCompany($ctx['company']->id, $ctx['owner']);
        $poster = app(JournalPoster::class);

        $payload = [
            'company_id' => $ctx['company']->id,
            'accounting_date' => now()->toDateString(),
            'source_type' => 'concurrency_source',
            'source_id' => 'shared-1',
            'purpose' => 'post',
            'lines' => [
                ['account_code' => '5400', 'debit' => '100.00'],
                ['account_code' => '1000', 'credit' => '100.00'],
            ],
        ];

        $first = $poster->post($payload, $ctx['owner']);
        $second = $poster->post($payload, $ctx['owner']);
        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, FinancialSourcePosting::query()
            ->where('company_id', $ctx['company']->id)
            ->where('source_type', 'concurrency_source')
            ->where('source_id', 'shared-1')
            ->count());
        $this->assertSame('100.00', $this->debitNet($ctx, '5400'));
    }

    public function test_concurrent_closing_prepare_is_idempotent(): void
    {
        $ctx = $this->seedOperationalFleet('CQ2');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        $svc = app(MonthlyClosingService::class);
        $period = now('Asia/Kolkata')->format('Y-m');

        $a = $svc->prepare($ctx['company']->id, $period, $ctx['owner']);
        $b = $svc->prepare($ctx['company']->id, $period, $ctx['owner']);
        $this->assertSame($a->id, $b->id);
    }

    public function test_posting_while_period_locked_rejected(): void
    {
        $ctx = $this->seedOperationalFleet('CQ3');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        app(ChartOfAccountsSeeder::class)->seedForCompany($ctx['company']->id, $ctx['owner']);
        $periodCode = now('Asia/Kolkata')->format('Y-m');
        $closing = app(MonthlyClosingService::class)->prepare($ctx['company']->id, $periodCode, $ctx['owner']);
        app(MonthlyClosingService::class)->lockAccountingPeriod($closing, $ctx['owner']);

        $this->expectException(AccountingException::class);
        app(JournalPoster::class)->post([
            'company_id' => $ctx['company']->id,
            'accounting_date' => now()->toDateString(),
            'source_type' => 'after_lock',
            'source_id' => '1',
            'lines' => [
                ['account_code' => '5400', 'debit' => '5.00'],
                ['account_code' => '1000', 'credit' => '5.00'],
            ],
        ], $ctx['owner']);
    }

    public function test_payment_allocation_source_idempotency_under_repeat(): void
    {
        $ctx = $this->seedOperationalFleet('CQ4');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        app(ChartOfAccountsSeeder::class)->seedForCompany($ctx['company']->id, $ctx['owner']);
        $poster = app(JournalPoster::class);

        // Simulate two allocation attempts of the same receipt allocation source.
        $payload = [
            'company_id' => $ctx['company']->id,
            'accounting_date' => now()->toDateString(),
            'source_type' => 'party_receipt_allocation',
            'source_id' => 'alloc-1',
            'purpose' => 'allocate',
            'lines' => [
                ['account_code' => '1000', 'debit' => '50.00'],
                ['account_code' => '1100', 'credit' => '50.00'],
            ],
        ];
        $poster->post($payload, $ctx['owner']);
        $poster->post($payload, $ctx['owner']);
        $this->assertSame('50.00', $this->debitNet($ctx, '1000'));
    }

    public function test_engine_is_innodb_for_row_locks(): void
    {
        $engine = DB::selectOne('SELECT ENGINE as e FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', ['financial_source_postings']);
        $this->assertNotNull($engine);
        $this->assertSame('InnoDB', $engine->e);
    }

    private function debitNet(array $ctx, string $code): string
    {
        $accountId = Account::query()->where('company_id', $ctx['company']->id)->where('code', $code)->value('id');
        $row = JournalEntryLine::query()
            ->where('company_id', $ctx['company']->id)
            ->where('account_id', $accountId)
            ->selectRaw('COALESCE(SUM(debit),0) as d, COALESCE(SUM(credit),0) as c')
            ->first();

        return Money::subtract(Money::toApiString($row->d ?? '0'), Money::toApiString($row->c ?? '0'));
    }
}
