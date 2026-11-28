<?php

namespace Tests\Feature\Accounting;

use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\Support\TransferTestHelpers;
use Tests\TestCase;

/**
 * Parallel requests from separate PHP processes, and lock contention, against transportpro_testing.
 *
 * Rows must be committed to be visible to the workers, and deadlock retry only works in an outermost
 * transaction, so this class cannot use RefreshDatabase.
 */
class PaymentAccountTransferConcurrencyTest extends TestCase
{
    use OperationsTestHelpers;
    use TenantTestHelpers;
    use TransferTestHelpers;

    private const WORKERS = 8;

    private const ROUNDS = 4;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('transportpro_testing', DB::connection()->getDatabaseName());
        $this->artisan('migrate:fresh')->assertSuccessful();
    }

    protected function tearDown(): void
    {
        // Committed rows remain, so the next RefreshDatabase test has to migrate again.
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    #[DataProvider('headerModes')]
    public function test_concurrent_identical_requests_post_once(bool $withHeader): void
    {
        $ctx = $this->seedTransferFleet('TCI');
        $token = $ctx['owner']->createToken('concurrency', ['access'])->plainTextToken;

        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $body = $this->transferBody($ctx);
            $request = [
                'token' => $token,
                'company_id' => $ctx['company']->id,
                'key' => $withHeader ? $body['client_uuid'] : null,
                'body' => $body,
            ];

            $responses = $this->sendInParallel(array_fill(0, self::WORKERS, $request));

            $this->assertAllCreated($responses);
            $this->assertCount(1, array_unique(array_map(fn (array $r): int => $r['body']['data']['transfer']['id'], $responses)));
            $this->assertPosted($ctx, $round);
        }
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function headerModes(): array
    {
        return ['header and client_uuid' => [true], 'client_uuid only' => [false]];
    }

    public function test_concurrent_distinct_transfers_with_identical_terms_all_post(): void
    {
        $ctx = $this->seedTransferFleet('TCD');
        $token = $ctx['owner']->createToken('concurrency', ['access'])->plainTextToken;
        $body = $this->transferBody($ctx);

        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $requests = [];
            for ($i = 0; $i < self::WORKERS; $i++) {
                $uuid = (string) Str::uuid();
                $requests[] = [
                    'token' => $token,
                    'company_id' => $ctx['company']->id,
                    'key' => $uuid,
                    'body' => array_replace($body, ['client_uuid' => $uuid]),
                ];
            }

            $this->assertAllCreated($this->sendInParallel($requests));
            $this->assertPosted($ctx, $round * self::WORKERS);
        }
    }

    public function test_lock_wait_timeout_is_not_retried(): void
    {
        $ctx = $this->seedTransferFleet('TCL');
        $body = $this->transferBody($ctx);
        $send = fn () => $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/payment-account-transfers', $body, [
            'Idempotency-Key' => $body['client_uuid'],
        ]);

        // A second connection holds the key row uncommitted, so the request has to wait for it.
        config(['database.connections.blocker' => config('database.connections.mysql')]);
        $blocker = DB::connection('blocker');
        $blocker->beginTransaction();
        $blocker->table('idempotency_keys')->insert([
            'company_id' => $ctx['company']->id,
            'user_id' => $ctx['owner']->id,
            'key' => $body['client_uuid'],
            'method' => 'POST',
            'path' => '/held',
            'request_hash' => str_repeat('0', 64),
            'expires_at' => now()->addDay(),
        ]);
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        $attempts = 0;
        Event::listen(function (TransactionBeginning $event) use (&$attempts): void {
            if ($event->connectionName === 'mysql' && $event->connection->transactionLevel() === 1) {
                $attempts++;
            }
        });

        $this->withoutExceptionHandling();
        try {
            try {
                $send();
                $this->fail('Expected a lock wait timeout');
            } catch (QueryException $e) {
                $this->assertSame(1205, $e->errorInfo[1] ?? null);
            }
            $this->assertSame(1, $attempts);
            $this->assertPosted($ctx, 0);
        } finally {
            $blocker->rollBack();
            DB::purge('blocker');
        }

        // Nothing was stored, so the same request succeeds once the lock is gone.
        $this->withExceptionHandling();
        $send()->assertCreated();
        $this->assertPosted($ctx, 1);
    }

    /**
     * @param  list<array<string, mixed>>  $requests
     * @return list<array{started_at: float, finished_at: float, status: int, body: array<string, mixed>}>
     */
    private function sendInParallel(array $requests): array
    {
        $startFile = sys_get_temp_dir().'/transfer-start-'.Str::uuid();
        $workers = [];
        foreach ($requests as $request) {
            $process = new Process([PHP_BINARY, base_path('tests/Support/transfer_worker.php')], base_path());
            $process->setInput(json_encode($request + ['start_file' => $startFile], JSON_THROW_ON_ERROR));
            $process->setTimeout(60);
            $process->start();
            $workers[] = $process;
        }

        try {
            // Release all workers at once, only after every one has booted and connected.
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
     * @param  list<array{status: int, body: array<string, mixed>}>  $responses
     */
    private function assertAllCreated(array $responses): void
    {
        foreach ($responses as $response) {
            $this->assertSame(201, $response['status'], (string) json_encode($response['body']['message'] ?? $response['body']));
        }
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function assertPosted(array $ctx, int $count): void
    {
        $this->assertDatabaseCount('payment_account_transfers', $count);
        $this->assertDatabaseCount('journal_entries', $count);
        $this->assertDatabaseCount('journal_entry_lines', $count * 2);
        $this->assertDatabaseCount('financial_source_postings', $count);
        $this->assertSame($count, DB::table('payment_account_transfers')->distinct()->count('journal_entry_id'));
        $this->assertSame($count, DB::table('journal_entries')->distinct()->count('journal_number'));
        $this->assertSame(bcmul((string) $count, '5.00', 2), $this->paymentAccountNet($ctx['bank']));
    }
}
