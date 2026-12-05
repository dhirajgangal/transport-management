<?php

namespace Tests\Feature\Accounting;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Accounting\Services\ChartOfAccountsSeeder;
use App\Domain\Fleet\Models\Partner;
use App\Domain\SaaS\Services\FeatureCatalogService;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/** Rows must be committed so the worker processes see them, hence no RefreshDatabase. */
class PartnerPaymentBalanceTest extends TestCase
{
    use OperationsTestHelpers;
    use TenantTestHelpers;

    private const PATH = '/api/v1/accounting/partner-current-transactions';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('transportpro_testing', DB::connection()->getDatabaseName());
        $this->artisan('migrate:fresh')->assertSuccessful();
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_a_partner_is_never_paid_more_than_is_payable_even_concurrently(): void
    {
        app(FeatureCatalogService::class)->seedDefaults();
        $ctx = $this->seedOperationalFleet('PPAY');
        $company = $ctx['company']->id;
        app(TenantContext::class)->set($company, null, TenantRole::Owner->value);
        app(ChartOfAccountsSeeder::class)->seedForCompany($company);
        $bank = PaymentAccount::query()->create([
            'company_id' => $company, 'uuid' => (string) Str::uuid(), 'name' => 'B', 'account_type' => 'bank', 'status' => 'active',
            'gl_account_id' => Account::query()->where('company_id', $company)->where('code', '1010')->firstOrFail()->id,
        ])->id;
        $partner = Partner::query()->create(['company_id' => $company, 'name' => 'Synthetic', 'status' => 'active'])->id;

        $body = fn (string $type, string $amount): array => [
            'partner_id' => $partner, 'transaction_type' => $type, 'transaction_date' => '2026-11-01', 'amount' => $amount,
            'client_uuid' => (string) Str::uuid(), 'payment_account_id' => $type === 'payment' ? $bank : null,
        ];
        $send = fn (string $type, string $amount) => $this->asOwnerJson($ctx, 'POST', self::PATH, $body($type, $amount));

        $send('payment', '1.00')->assertStatus(422);
        $send('debit', '1.00')->assertStatus(422)->assertJsonPath('error.code', 'partner_balance_would_be_negative');
        $send('opening', '100.00')->assertCreated();
        $send('payment', '100.01')->assertStatus(422)->assertJsonPath('error.code', 'partner_payment_exceeds_balance');
        $send('payment', '40.00')->assertCreated();

        // 60.00 remains; six parallel payments of 25.00 can only succeed twice.
        $token = $ctx['owner']->createToken('concurrency', ['access'])->plainTextToken;
        $start = sys_get_temp_dir().'/partner-start-'.Str::uuid();
        $workers = [];
        for ($i = 0; $i < 6; $i++) {
            $request = $body('payment', '25.00');
            $process = new Process([PHP_BINARY, base_path('tests/Support/transfer_worker.php')], base_path());
            $process->setInput(json_encode([
                'token' => $token, 'company_id' => $company, 'key' => $request['client_uuid'],
                'path' => self::PATH, 'body' => $request, 'start_file' => $start,
            ], JSON_THROW_ON_ERROR));
            $process->setTimeout(60);
            $process->start();
            $workers[] = $process;
        }
        foreach ($workers as $process) {
            $process->waitUntil(fn (): bool => str_contains($process->getOutput(), "ready\n"));
        }
        touch($start);
        $statuses = [];
        foreach ($workers as $process) {
            $process->wait();
            $lines = explode("\n", trim($process->getOutput()));
            $statuses[] = json_decode((string) end($lines), true, flags: JSON_THROW_ON_ERROR)['status'];
        }
        unlink($start);
        sort($statuses);

        $this->assertSame([201, 201, 422, 422, 422, 422], $statuses);
        $this->assertSame('90.00', (string) DB::table('partner_current_transactions')->where('transaction_type', 'payment')->sum('amount'));
        $this->assertSame(4, DB::table('journal_entries')->count());

        // The opening has been mostly paid out, so taking it back would go below zero.
        $opening = DB::table('partner_current_transactions')->where('transaction_type', 'opening')->value('id');
        $this->asOwnerJson($ctx, 'POST', self::PATH."/{$opening}/reverse", ['reason' => 'x'])
            ->assertStatus(422)->assertJsonPath('error.code', 'partner_balance_would_be_negative');
        $payment = DB::table('partner_current_transactions')->where('transaction_type', 'payment')->value('id');
        $this->asOwnerJson($ctx, 'POST', self::PATH."/{$payment}/reverse", ['reason' => 'x'])->assertSuccessful();
    }
}
