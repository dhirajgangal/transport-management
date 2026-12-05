<?php

namespace Tests\Feature\Accounting;

use App\Domain\Accounting\Models\Payable;
use App\Domain\Accounting\Models\Receivable;
use App\Domain\Accounting\Services\FreightReceivableService;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Models\TripLoad;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\Support\TransferTestHelpers;
use Tests\TestCase;

/**
 * Parallel money requests from separate PHP processes. Rows must be committed to be visible to the
 * workers, so this class cannot use RefreshDatabase.
 */
class SettlementConcurrencyTest extends TestCase
{
    use OperationsTestHelpers;
    use TenantTestHelpers;
    use TransferTestHelpers;

    private const WORKERS = 6;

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

    public function test_identical_receipts_payments_and_recharges_post_once(): void
    {
        $ctx = $this->fleet('SCA');
        $wallet = $this->wallet($ctx);

        foreach ($this->creations($ctx, $wallet) as [$path, $table, $body]) {
            for ($round = 1; $round <= 3; $round++) {
                $body['client_uuid'] = (string) Str::uuid();
                $journals = DB::table('journal_entries')->count();

                $responses = $this->sendInParallel($ctx, array_fill(0, self::WORKERS, [$path, $body]));

                $this->assertStatuses(array_fill(0, self::WORKERS, 201), $responses);
                $this->assertDatabaseCount($table, $round);
                $this->assertDatabaseCount('journal_entries', $journals + 1);
            }
        }
    }

    public function test_distinct_requests_with_identical_terms_all_post(): void
    {
        $ctx = $this->fleet('SCB');
        $wallet = $this->wallet($ctx);

        foreach ($this->creations($ctx, $wallet) as [$path, $table, $body]) {
            $requests = [];
            for ($i = 0; $i < self::WORKERS; $i++) {
                $requests[] = [$path, ['client_uuid' => (string) Str::uuid()] + $body];
            }

            $this->assertStatuses(array_fill(0, self::WORKERS, 201), $this->sendInParallel($ctx, $requests));
            $this->assertDatabaseCount($table, self::WORKERS);
        }
    }

    public function test_cancel_racing_a_post_has_exactly_one_outcome(): void
    {
        $ctx = $this->fleet('SCC');
        $wallet = $this->wallet($ctx);

        foreach ($this->creations($ctx, $wallet) as [$path, $table, $body]) {
            for ($round = 1; $round <= 4; $round++) {
                $body['client_uuid'] = (string) Str::uuid();
                $before = DB::table($table)->count();

                [$post, $cancel] = $this->sendInParallel($ctx, [[$path, $body], ["$path/{$body['client_uuid']}/cancel", []]]);

                $this->assertSame(200, $cancel['status'], (string) json_encode($cancel['body']));
                $posted = DB::table($table)->count() - $before;
                if ($cancel['body']['data']['state'] === 'cancelled') {
                    $this->assertSame(409, $post['status'], (string) json_encode($post['body']));
                    $this->assertSame(0, $posted);
                } else {
                    $this->assertSame(201, $post['status'], (string) json_encode($post['body']));
                    $this->assertSame(1, $posted);
                }
            }
        }
    }

    public function test_concurrent_account_creation_with_one_key_creates_one_record(): void
    {
        $ctx = $this->fleet('SCE');
        $creations = [
            ['/api/v1/accounting/fastag-accounts', 'fastag_accounts', ['name' => 'Wallet', 'vehicle_id' => $ctx['vehicle']->id, 'opening_balance' => '0.00']],
            ['/api/v1/accounting/vehicle-loans', 'vehicle_loans', ['vehicle_id' => $ctx['vehicle']->id, 'lender_name' => 'QA Lender', 'original_principal' => '1000.00', 'start_date' => now()->toDateString()]],
            ['/api/v1/accounting/cash-credit-facilities', 'cash_credit_facilities', ['name' => 'QA CC', 'lender_name' => 'QA Lender', 'credit_limit' => '1000.00']],
        ];

        foreach ($creations as [$path, $table, $body]) {
            $key = (string) Str::uuid();
            $responses = $this->sendInParallel($ctx, array_fill(0, self::WORKERS, [$path, $body, $key]));

            $this->assertStatuses(array_fill(0, self::WORKERS, 201), $responses);
            $this->assertDatabaseCount($table, 1);
        }
    }

    public function test_concurrent_allocations_apply_once_and_never_over_allocate(): void
    {
        $ctx = $this->fleet('SCD');
        $receivable = $this->receivable($ctx, '1000.00');
        $payable = Payable::query()->create([
            'company_id' => $ctx['company']->id, 'fuel_pump_id' => $ctx['pump']->id, 'payable_type' => 'diesel',
            'affects_payable' => true, 'amount' => '1000.00', 'outstanding_amount' => '1000.00',
            'accounting_date' => now()->toDateString(), 'source_type' => 'test', 'source_id' => 'scd',
        ]);
        [$receipts, $payments] = $this->creations($ctx, 0);

        foreach ([[$receipts, 'party_receipt', 'receivable_id', $receivable], [$payments, 'pump_payment', 'payable_id', $payable]] as [$creation, $name, $key, $target]) {
            [$path, , $body] = $creation;
            $id = $this->asOwnerJson($ctx, 'POST', $path, ['client_uuid' => (string) Str::uuid(), 'amount' => '2000.00'] + $body)
                ->assertCreated()->json("data.$name.id");
            $uri = "$path/$id/allocate";
            $allocation = fn (string $amount): array => [$key => $target->id, 'amount' => $amount, 'client_uuid' => (string) Str::uuid()];

            // One intent sent many times applies once.
            $same = $allocation('100.00');
            $this->assertStatuses(array_fill(0, self::WORKERS, 200), $this->sendInParallel($ctx, array_fill(0, self::WORKERS, [$uri, $same])));
            $this->assertSame('900.00', Money::toApiString($target->fresh()->outstanding_amount));

            // Six distinct intents of 300 against 900 outstanding: only three fit.
            $requests = [];
            for ($i = 0; $i < self::WORKERS; $i++) {
                $requests[] = [$uri, $allocation('300.00')];
            }
            $statuses = array_column($this->sendInParallel($ctx, $requests), 'status');
            sort($statuses);
            $this->assertSame([200, 200, 200, 422, 422, 422], $statuses);
            $this->assertSame('0.00', Money::toApiString($target->fresh()->outstanding_amount));
        }
    }

    /** @param  array<string, mixed>  $ctx */
    private function receivable(array $ctx, string $freight): Receivable
    {
        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id, 'driver_id' => $ctx['driver']->id, 'party_id' => $ctx['party']->id,
            'freight_amount' => $freight, 'planned_start_date' => now()->toDateString(),
        ])->assertCreated()->json('data.trip.id');
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/start", ['odometer_start' => '1000.0'])->assertOk();
        $load = TripLoad::query()->where('trip_id', $tripId)->orderBy('id')->firstOrFail();
        $load->update(['party_id' => $ctx['party']->id, 'freight_amount' => $freight, 'freight_amount_is_set' => true]);
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);

        return app(FreightReceivableService::class)->recognizeLoad($load->fresh(), $ctx['owner']);
    }

    /** @return array<string, mixed> */
    private function fleet(string $prefix): array
    {
        $ctx = $this->seedTransferFleet($prefix);
        $ctx['token'] = $ctx['owner']->createToken('concurrency', ['access'])->plainTextToken;

        return $ctx;
    }

    /** @param  array<string, mixed>  $ctx */
    private function wallet(array $ctx): int
    {
        return (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', [
            'name' => 'Wallet', 'vehicle_id' => $ctx['vehicle']->id, 'opening_balance' => '0.00',
        ])->assertCreated()->json('data.fastag_account.id');
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return list<array{string, string, array<string, mixed>}>
     */
    private function creations(array $ctx, int $wallet): array
    {
        $today = now()->toDateString();
        $money = ['payment_account_id' => $ctx['cash']->id, 'amount' => '5.00'];
        $all = [
            ['/api/v1/accounting/party-receipts', 'party_receipts', $money + ['party_id' => $ctx['party']->id, 'receipt_date' => $today]],
            ['/api/v1/accounting/pump-payments', 'pump_payments', $money + ['fuel_pump_id' => $ctx['pump']->id, 'payment_date' => $today]],
        ];
        if ($wallet !== 0) {
            $all[] = ["/api/v1/accounting/fastag-accounts/$wallet/recharges", 'fastag_transactions', $money + ['transaction_date' => $today]];
        }

        return $all;
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  list<array{0: string, 1: array<string, mixed>, 2?: string}>  $requests  path, body, key
     * @return list<array{started_at: float, finished_at: float, status: int, body: array<string, mixed>}>
     */
    private function sendInParallel(array $ctx, array $requests): array
    {
        $startFile = sys_get_temp_dir().'/settlement-start-'.Str::uuid();
        $workers = [];
        foreach ($requests as $request) {
            [$path, $body] = $request;
            $process = new Process([PHP_BINARY, base_path('tests/Support/transfer_worker.php')], base_path());
            $process->setInput(json_encode([
                'token' => $ctx['token'], 'company_id' => $ctx['company']->id, 'key' => $request[2] ?? null,
                'path' => $path, 'body' => (object) $body, 'start_file' => $startFile,
            ], JSON_THROW_ON_ERROR));
            $process->setTimeout(60);
            $process->start();
            $workers[] = $process;
        }

        try {
            foreach ($workers as $process) {
                $process->waitUntil(fn (): bool => str_contains($process->getOutput(), "ready\n"));
                $this->assertStringContainsString('ready', $process->getOutput(), $process->getErrorOutput());
            }
            touch($startFile);

            $responses = [];
            foreach ($workers as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
                $lines = explode("\n", trim($process->getOutput()));
                $responses[] = json_decode((string) end($lines), true, flags: JSON_THROW_ON_ERROR);
            }
        } finally {
            if (file_exists($startFile)) {
                unlink($startFile);
            }
        }

        // The requests must really have overlapped, or this proves nothing about concurrency.
        $this->assertLessThan(
            min(array_column($responses, 'finished_at')),
            max(array_column($responses, 'started_at')),
        );

        return $responses;
    }

    /**
     * @param  list<int>  $expected
     * @param  list<array{status: int, body: array<string, mixed>}>  $responses
     */
    private function assertStatuses(array $expected, array $responses): void
    {
        $this->assertSame($expected, array_column($responses, 'status'), (string) json_encode(array_column($responses, 'body')));
    }
}
