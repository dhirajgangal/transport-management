<?php

namespace Tests\Feature\Accounting;

use App\Domain\Accounting\Enums\AccountingPeriodStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\AccountingPeriod;
use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Accounting\Models\PaymentAccountTransfer;
use App\Domain\Accounting\Services\AccountingPeriodService;
use App\Domain\Accounting\Services\JournalReversalService;
use App\Domain\Accounting\Services\PaymentAccountTransferService;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\Support\TransferTestHelpers;
use Tests\TestCase;

class PaymentAccountTransferReplayTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;
    use TransferTestHelpers;

    private const URI = '/api/v1/accounting/payment-account-transfers';

    private bool $failTransferCreate = false;

    public function test_repeating_a_keyed_request_returns_the_original_result(): void
    {
        $ctx = $this->seedTransferFleet('TRK');
        $body = $this->transferBody($ctx);

        $first = $this->send($ctx, $body)->assertCreated();
        $repeat = $this->send($ctx, $body)->assertCreated();

        $this->assertEquals($first->json('data'), $repeat->json('data'));
        $this->assertPosted(1);
        $this->assertSame('5.00', $this->paymentAccountNet($ctx['bank']));
        $this->assertSame('-5.00', $this->paymentAccountNet($ctx['cash']));
    }

    public function test_new_intent_with_identical_terms_posts_its_own_journal(): void
    {
        $ctx = $this->seedTransferFleet('TRN');
        $body = $this->transferBody($ctx);
        $again = array_replace($body, ['client_uuid' => (string) Str::uuid()]);

        $first = $this->send($ctx, $body)->assertCreated()->json('data.transfer');
        $second = $this->send($ctx, $again)->assertCreated()->json('data.transfer');

        $this->assertNotSame($first['id'], $second['id']);
        $this->assertNotSame($first['journal_entry_id'], $second['journal_entry_id']);
        $this->assertPosted(2);
        foreach ([[$body, $first], [$again, $second]] as [$sent, $transfer]) {
            $this->assertDatabaseHas('journal_entries', [
                'id' => $transfer['journal_entry_id'],
                'source_type' => 'payment_account_transfer',
                'source_id' => $sent['client_uuid'],
                'total_debit' => '5.00',
                'total_credit' => '5.00',
            ]);
        }
        $this->assertSame('10.00', $this->paymentAccountNet($ctx['bank']));
        $statement = $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/payment-accounts/{$ctx['bank']->id}/statement")
            ->assertOk()->json('data.statement');
        $this->assertSame('10.00', $statement['closing_balance']);
    }

    public function test_changed_payload_under_the_same_key_is_rejected(): void
    {
        $ctx = $this->seedTransferFleet('TRC');
        $body = $this->transferBody($ctx);
        $this->send($ctx, $body)->assertCreated();

        $this->send($ctx, array_replace($body, ['amount' => '7.00']))
            ->assertConflict()->assertJsonPath('error.code', 'idempotency_conflict');
        $this->assertPosted(1);
    }

    public function test_client_uuid_replays_after_the_stored_key_expires(): void
    {
        $ctx = $this->seedTransferFleet('TRE');
        $body = $this->transferBody($ctx) + ['notes' => 'weekly', 'transaction_reference' => 'UTR-1'];
        $first = $this->send($ctx, $body)->assertCreated()->json('data.transfer');

        DB::table('idempotency_keys')->update(['expires_at' => now()->subMinute()]);
        $replayed = $this->send($ctx, $body)->assertCreated()->json('data.transfer');
        $this->assertEquals($first, $replayed);

        foreach ([
            ['amount' => '7.00'],
            ['from_payment_account_id' => $ctx['bank']->id, 'to_payment_account_id' => $ctx['cash']->id],
            ['transfer_date' => now()->subDay()->toDateString()],
            ['notes' => 'monthly'],
            ['transaction_reference' => 'UTR-2'],
        ] as $change) {
            DB::table('idempotency_keys')->delete();
            $this->send($ctx, array_replace($body, $change))
                ->assertConflict()->assertJsonPath('error.code', 'idempotency_conflict');
        }
        $this->assertPosted(1);
    }

    public function test_client_uuid_alone_protects_a_request_without_the_header(): void
    {
        $ctx = $this->seedTransferFleet('TRH');
        $body = $this->transferBody($ctx, '5');

        $first = $this->asOwnerJson($ctx, 'POST', self::URI, $body)->assertCreated()->json('data.transfer');
        // The same money written with decimals is the same intent.
        $repeat = $this->asOwnerJson($ctx, 'POST', self::URI, array_replace($body, ['amount' => '5.00']))
            ->assertCreated()->json('data.transfer');

        $this->assertEquals($first, $repeat);
        $this->assertDatabaseCount('idempotency_keys', 0);
        $this->assertPosted(1);
    }

    public function test_another_user_cannot_claim_an_existing_client_uuid(): void
    {
        $ctx = $this->seedTransferFleet('TRU');
        $data = $this->transferBody($ctx) + ['company_id' => $ctx['company']->id];
        $service = app(PaymentAccountTransferService::class);
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        $service->transfer($data, $ctx['owner']);

        try {
            $service->transfer($data, $ctx['staff']);
            $this->fail('Expected idempotency_conflict');
        } catch (AccountingException $e) {
            $this->assertSame('idempotency_conflict', $e->errorCode);
        }
        $this->assertPosted(1);
    }

    /**
     * @param  array<string, mixed>  $change
     */
    #[DataProvider('invalidFields')]
    public function test_invalid_input_is_a_validation_error(string $field, array $change): void
    {
        $ctx = $this->seedTransferFleet('TRV');

        $response = $this->send($ctx, array_replace($this->transferBody($ctx), $change))->assertUnprocessable();

        $response->assertJsonValidationErrors($field);
        $this->assertNothingPosted();
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function invalidFields(): array
    {
        return [
            'missing client_uuid' => ['client_uuid', ['client_uuid' => null]],
            'malformed client_uuid' => ['client_uuid', ['client_uuid' => 'transfer-1']],
            'timestamp date' => ['transfer_date', ['transfer_date' => '2026-11-28T00:00:00+05:30']],
            'worded date' => ['transfer_date', ['transfer_date' => '28 November 2026']],
            'text amount' => ['amount', ['amount' => 'five']],
            'three decimals' => ['amount', ['amount' => '5.001']],
            'negative amount' => ['amount', ['amount' => '-5.00']],
            'too many digits' => ['amount', ['amount' => '1000000000000.00']],
        ];
    }

    public function test_rejected_requests_leave_nothing_and_the_same_key_can_succeed(): void
    {
        $ctx = $this->seedTransferFleet('TRR');
        $other = $this->seedTransferFleet('TRRX');
        $body = $this->transferBody($ctx);

        $this->send($ctx, array_replace($body, ['to_payment_account_id' => $other['bank']->id]))->assertNotFound();
        $this->send($ctx, array_replace($body, ['to_payment_account_id' => $ctx['cash']->id]))
            ->assertUnprocessable()->assertJsonPath('error.code', 'same_payment_account');
        $this->send($ctx, array_replace($body, ['amount' => '0.00']))
            ->assertUnprocessable()->assertJsonPath('error.code', 'invalid_transfer_amount');
        $this->assertNothingPosted();

        $this->setPeriodStatus($ctx, AccountingPeriodStatus::Locked);
        $this->send($ctx, $body)->assertUnprocessable()->assertJsonPath('error.code', 'period_locked');
        $this->assertNothingPosted();

        $this->setPeriodStatus($ctx, AccountingPeriodStatus::Open);
        $this->send($ctx, $body)->assertCreated();
        $this->assertPosted(1);
    }

    public function test_period_lock_allows_replay_but_rejects_a_new_transfer(): void
    {
        $ctx = $this->seedTransferFleet('TRL');
        $body = $this->transferBody($ctx);
        $first = $this->send($ctx, $body)->assertCreated()->json('data.transfer');
        $this->setPeriodStatus($ctx, AccountingPeriodStatus::Locked);

        $this->assertEquals($first, $this->send($ctx, $body)->assertCreated()->json('data.transfer'));
        DB::table('idempotency_keys')->delete();
        $this->assertEquals($first, $this->send($ctx, $body)->assertCreated()->json('data.transfer'));
        $this->send($ctx, array_replace($body, ['client_uuid' => (string) Str::uuid()]))
            ->assertUnprocessable()->assertJsonPath('error.code', 'period_locked');
        $this->assertPosted(1);
    }

    public function test_new_transfer_after_a_reversal_posts_a_fresh_journal(): void
    {
        $ctx = $this->seedTransferFleet('TRB');
        $body = $this->transferBody($ctx);
        $first = $this->send($ctx, $body)->assertCreated()->json('data.transfer');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        app(JournalReversalService::class)->reverse(
            JournalEntry::query()->findOrFail($first['journal_entry_id']),
            'entered in error',
            $ctx['owner'],
        );

        $second = $this->send($ctx, array_replace($body, ['client_uuid' => (string) Str::uuid()]))
            ->assertCreated()->json('data.transfer');

        $this->assertNotSame($first['journal_entry_id'], $second['journal_entry_id']);
        $this->assertDatabaseHas('journal_entries', ['id' => $second['journal_entry_id'], 'status' => 'posted']);
        $this->assertSame('5.00', $this->paymentAccountNet($ctx['bank']));
        $this->assertEquals($first, $this->send($ctx, $body)->assertCreated()->json('data.transfer'));
        $this->assertDatabaseCount('payment_account_transfers', 2);
    }

    public function test_failure_after_the_journal_rolls_back_everything(): void
    {
        $ctx = $this->seedTransferFleet('TRF');
        $body = $this->transferBody($ctx);
        $this->failTransferCreate = true;
        PaymentAccountTransfer::creating(function (): void {
            if ($this->failTransferCreate) {
                throw new RuntimeException('simulated failure after posting');
            }
        });

        $this->send($ctx, $body)->assertServerError();
        $this->assertNothingPosted();

        $this->failTransferCreate = false;
        $this->send($ctx, $body)->assertCreated();
        $this->assertPosted(1);
    }

    public function test_client_uuid_is_scoped_to_the_company(): void
    {
        $a = $this->seedTransferFleet('TRSA');
        $b = $this->seedTransferFleet('TRSB');
        $body = $this->transferBody($a);
        $first = $this->send($a, $body)->assertCreated()->json('data.transfer');
        $second = $this->send($b, array_replace($this->transferBody($b), ['client_uuid' => $body['client_uuid']]))
            ->assertCreated()->json('data.transfer');

        $this->assertNotSame($first['id'], $second['id']);
        $this->assertSame($b['company']->id, $second['company_id']);
        $this->assertPosted(2);
    }

    public function test_database_refuses_a_second_row_for_one_client_uuid(): void
    {
        $ctx = $this->seedTransferFleet('TRD');
        $this->send($ctx, $this->transferBody($ctx))->assertCreated();
        $row = (array) DB::table('payment_account_transfers')->first();
        unset($row['id']);

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('payment_account_transfers')->insert(array_replace($row, ['uuid' => (string) Str::uuid()]));
    }

    public function test_status_lookup_returns_the_posted_transfer_without_writing(): void
    {
        $ctx = $this->seedTransferFleet('TRQ');
        $body = $this->transferBody($ctx);
        $posted = $this->send($ctx, $body)->assertCreated()->json('data.transfer');
        $before = $this->writtenRows();

        $found = $this->lookUp($ctx, $body['client_uuid'])->assertOk()->json('data.transfer');

        $this->assertEquals($posted, $found);
        $this->assertSame($before, $this->writtenRows());
    }

    public function test_status_lookup_reports_not_found_with_its_own_code(): void
    {
        $ctx = $this->seedTransferFleet('TRM');
        $uuid = (string) Str::uuid();
        $before = $this->writtenRows();

        $this->lookUp($ctx, $uuid)->assertNotFound()->assertJsonPath('error.code', 'transfer_not_found');
        // A malformed id never reaches the lookup, so it cannot be read as "not posted".
        $this->assertNotSame(
            'transfer_not_found',
            $this->lookUp($ctx, 'not-a-uuid')->assertNotFound()->json('error.code'),
        );
        $this->assertSame($before, $this->writtenRows());
    }

    public function test_status_lookup_is_scoped_to_the_company_and_permission(): void
    {
        $a = $this->seedTransferFleet('TRPA');
        $b = $this->seedTransferFleet('TRPB');
        $body = $this->transferBody($a);
        $this->send($a, $body)->assertCreated();
        $uri = self::URI.'/'.$body['client_uuid'];

        $this->lookUp($b, $body['client_uuid'])->assertNotFound()->assertJsonPath('error.code', 'transfer_not_found');
        $this->asStaffJson($a, 'GET', $uri)->assertForbidden();
        $this->asDriverJson($a, 'GET', $uri)->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function lookUp(array $ctx, string $clientUuid): TestResponse
    {
        return $this->asOwnerJson($ctx, 'GET', self::URI.'/'.$clientUuid);
    }

    /**
     * @return array<string, int>
     */
    private function writtenRows(): array
    {
        $tables = ['payment_account_transfers', 'journal_entries', 'journal_entry_lines', 'financial_source_postings', 'idempotency_keys'];

        return array_combine($tables, array_map(fn (string $table): int => DB::table($table)->count(), $tables));
    }

    /**
     * Sends the header and body the mobile client sends.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $body
     */
    private function send(array $ctx, array $body): TestResponse
    {
        $headers = is_string($body['client_uuid']) ? ['Idempotency-Key' => $body['client_uuid']] : [];

        return $this->asOwnerJson($ctx, 'POST', self::URI, $body, $headers);
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function setPeriodStatus(array $ctx, AccountingPeriodStatus $status): void
    {
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        $period = app(AccountingPeriodService::class)
            ->ensureMonthlyPeriod($ctx['company']->id, now()->toDateString());
        AccountingPeriod::query()->whereKey($period->id)->update(['status' => $status->value]);
    }

    /** Every transfer has its own balanced two-line journal and source posting. */
    private function assertPosted(int $count): void
    {
        $this->assertDatabaseCount('payment_account_transfers', $count);
        $this->assertDatabaseCount('journal_entries', $count);
        $this->assertDatabaseCount('journal_entry_lines', $count * 2);
        $this->assertDatabaseCount('financial_source_postings', $count);
        $this->assertSame($count, DB::table('payment_account_transfers')->distinct()->count('journal_entry_id'));
    }

    private function assertNothingPosted(): void
    {
        $this->assertPosted(0);
        $this->assertDatabaseCount('idempotency_keys', 0);
    }
}
