<?php

namespace Tests\Feature\Accounting;

use App\Domain\Accounting\Models\FinancialSourcePosting;
use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Accounting\Models\PaymentAccountTransfer;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\Support\TransferTestHelpers;
use Tests\TestCase;

/**
 * A transfer and its cancellation in separate processes against transportpro_testing, with one of them
 * paused inside its transaction at a chosen point. Rows must be committed to be visible to the other
 * process, so this class cannot use RefreshDatabase.
 */
class PaymentAccountTransferCancelRaceTest extends TestCase
{
    use OperationsTestHelpers;
    use TenantTestHelpers;
    use TransferTestHelpers;

    private const URI = '/api/v1/accounting/payment-account-transfers';

    /** Long enough for an unblocked request to finish. */
    private const SETTLE_SECONDS = 3;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('transportpro_testing', DB::connection()->getDatabaseName());
        $this->artisan('migrate:fresh')->assertSuccessful();
    }

    protected function tearDown(): void
    {
        array_map(fn (string $file) => is_file($file) && unlink($file), $this->files);
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    /**
     * The transfer has written its source posting and not committed. The cancellation has to wait for
     * it and then report the posted transfer.
     */
    #[DataProvider('isolationLevels')]
    public function test_cancel_waits_for_a_transfer_that_holds_the_key(string $isolation): void
    {
        [$ctx, $transfer, $cancel] = $this->requests('TXA', $isolation);

        [$posted, $cancelled, $cancelWaited] = $this->interleave(
            $transfer, ['event' => 'creating', 'model' => PaymentAccountTransfer::class], $cancel,
        );

        $this->assertTrue($cancelWaited);
        $this->assertPostedWins($ctx, $posted, $cancelled);
    }

    /**
     * The cancellation has written the key and not committed. The transfer has to wait and be refused.
     */
    #[DataProvider('isolationLevels')]
    public function test_transfer_waits_for_a_cancellation_that_holds_the_key(string $isolation): void
    {
        [$ctx, $transfer, $cancel] = $this->requests('TXB', $isolation);

        [$cancelled, $posted, $transferWaited] = $this->interleave(
            $cancel, ['event' => 'created', 'model' => FinancialSourcePosting::class], $transfer,
        );

        $this->assertTrue($transferWaited);
        $this->assertCancelWins($ctx, $posted, $cancelled);
    }

    /**
     * The transfer has found the key free and is about to write its journal. Under REPEATABLE READ its
     * lock holds the cancellation back. Under READ COMMITTED the cancellation commits first, and the
     * unique key then refuses the transfer.
     */
    #[DataProvider('isolationLevels')]
    public function test_cancel_during_the_window_after_the_transfer_has_looked(string $isolation): void
    {
        [$ctx, $transfer, $cancel] = $this->requests('TXC', $isolation);

        [$posted, $cancelled, $cancelWaited] = $this->interleave(
            $transfer, ['event' => 'creating', 'model' => JournalEntry::class], $cancel,
        );

        if ($isolation === 'repeatable read') {
            $this->assertTrue($cancelWaited);
            $this->assertPostedWins($ctx, $posted, $cancelled);
        } else {
            $this->assertFalse($cancelWaited);
            $this->assertCancelWins($ctx, $posted, $cancelled);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function isolationLevels(): array
    {
        return ['repeatable read' => ['repeatable read'], 'read committed' => ['read committed']];
    }

    /**
     * @return array{array<string, mixed>, array<string, mixed>, array<string, mixed>}
     */
    private function requests(string $prefix, string $isolation): array
    {
        $ctx = $this->seedTransferFleet($prefix);
        $token = $ctx['owner']->createToken('race', ['access'])->plainTextToken;
        $body = $this->transferBody($ctx);
        $shared = ['token' => $token, 'company_id' => $ctx['company']->id, 'isolation' => $isolation];

        return [
            $ctx,
            $shared + ['key' => $body['client_uuid'], 'body' => $body],
            $shared + ['key' => null, 'body' => (object) [], 'path' => self::URI.'/'.$body['client_uuid'].'/cancel'],
        ];
    }

    /**
     * Runs `first` until it pauses, starts `second`, notes whether it could finish, then resumes `first`.
     *
     * @param  array<string, mixed>  $first
     * @param  array{event: string, model: class-string}  $pause
     * @param  array<string, mixed>  $second
     * @return array{array<string, mixed>, array<string, mixed>, bool}
     */
    private function interleave(array $first, array $pause, array $second): array
    {
        $paused = $this->file('paused');
        $resume = $this->file('resume');
        $one = $this->start($first + ['pause' => $pause + ['paused_file' => $paused, 'resume_file' => $resume]]);
        $this->await(fn (): bool => file_exists($paused), $one, 'the first request never reached its pause');

        $two = $this->start($second);
        $until = microtime(true) + self::SETTLE_SECONDS;
        while ($two->isRunning() && microtime(true) < $until) {
            usleep(20_000);
        }
        $secondWaited = $two->isRunning();
        touch($resume);

        return [$this->responseOf($one), $this->responseOf($two), $secondWaited];
    }

    /**
     * @param  array<string, mixed>  $request
     */
    private function start(array $request): Process
    {
        $startFile = $this->file('start');
        $process = new Process([PHP_BINARY, base_path('tests/Support/transfer_worker.php')], base_path());
        $process->setInput(json_encode($request + ['start_file' => $startFile], JSON_THROW_ON_ERROR));
        $process->setTimeout(60);
        $process->start();
        $this->await(fn (): bool => str_contains($process->getOutput(), "ready\n"), $process, 'the worker did not start');
        touch($startFile);

        return $process;
    }

    private function await(callable $condition, Process $process, string $failure): void
    {
        $until = microtime(true) + 20;
        do {
            // Read the state first, so a process that has just exited still gets one more look.
            $waiting = $process->isRunning() && microtime(true) < $until;
            clearstatcache();
            if ($condition()) {
                return;
            }
            usleep(5_000);
        } while ($waiting);

        $this->fail($failure.': '.$process->getOutput().$process->getErrorOutput());
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    private function responseOf(Process $process): array
    {
        $process->wait();
        $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
        $lines = explode("\n", trim($process->getOutput()));

        return json_decode((string) end($lines), true, flags: JSON_THROW_ON_ERROR);
    }

    private function file(string $name): string
    {
        return $this->files[] = sys_get_temp_dir().'/transfer-'.$name.'-'.Str::uuid();
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $posted
     * @param  array<string, mixed>  $cancelled
     */
    private function assertPostedWins(array $ctx, array $posted, array $cancelled): void
    {
        $this->assertSame(201, $posted['status'], (string) json_encode($posted['body']));
        $this->assertSame(200, $cancelled['status'], (string) json_encode($cancelled['body']));
        $this->assertSame('posted', $cancelled['body']['data']['state']);
        $this->assertSame($posted['body']['data']['transfer']['id'], $cancelled['body']['data']['transfer']['id']);
        $this->assertDatabaseCount('payment_account_transfers', 1);
        $this->assertDatabaseCount('journal_entries', 1);
        $this->assertDatabaseCount('financial_source_postings', 1);
        $this->assertDatabaseHas('financial_source_postings', ['status' => 'posted']);
        $this->assertSame('5.00', $this->paymentAccountNet($ctx['bank']));
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $posted
     * @param  array<string, mixed>  $cancelled
     */
    private function assertCancelWins(array $ctx, array $posted, array $cancelled): void
    {
        $this->assertSame(200, $cancelled['status'], (string) json_encode($cancelled['body']));
        $this->assertSame('cancelled', $cancelled['body']['data']['state']);
        $this->assertSame(409, $posted['status'], (string) json_encode($posted['body']));
        $this->assertSame('transfer_cancelled', $posted['body']['error']['code']);
        $this->assertDatabaseCount('payment_account_transfers', 0);
        $this->assertDatabaseCount('journal_entries', 0);
        $this->assertDatabaseCount('journal_entry_lines', 0);
        $this->assertDatabaseCount('idempotency_keys', 0);
        $this->assertDatabaseCount('financial_source_postings', 1);
        $this->assertDatabaseHas('financial_source_postings', ['status' => 'cancelled', 'journal_entry_id' => null]);
        $this->assertSame('0.00', $this->paymentAccountNet($ctx['bank']));
    }
}
