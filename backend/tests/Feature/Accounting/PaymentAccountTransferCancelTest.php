<?php

namespace Tests\Feature\Accounting;

use App\Domain\Accounting\Enums\AccountingPeriodStatus;
use App\Domain\Accounting\Models\AccountingPeriod;
use App\Domain\Accounting\Models\FinancialSourcePosting;
use App\Domain\Accounting\Services\AccountingPeriodService;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\AuditEvent;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\Support\TransferTestHelpers;
use Tests\TestCase;

class PaymentAccountTransferCancelTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;
    use TransferTestHelpers;

    private const URI = '/api/v1/accounting/payment-account-transfers';

    private bool $failAudit = false;

    public function test_cancelling_an_unposted_transfer_closes_its_key(): void
    {
        $ctx = $this->seedTransferFleet('TCN');
        $uuid = (string) Str::uuid();

        $this->cancel($ctx, $uuid)->assertOk()
            ->assertJsonPath('data.state', 'cancelled')
            ->assertJsonPath('data.client_uuid', $uuid);

        $this->assertDatabaseHas('financial_source_postings', [
            'company_id' => $ctx['company']->id,
            'source_type' => 'payment_account_transfer',
            'source_id' => $uuid,
            'purpose' => 'transfer',
            'status' => 'cancelled',
            'journal_entry_id' => null,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'action' => 'payment_account.transfer_cancelled',
            'company_id' => $ctx['company']->id,
            'actor_user_id' => $ctx['owner']->id,
        ]);
        $this->assertNoMoneyMoved($ctx);
    }

    public function test_a_late_request_cannot_post_a_cancelled_transfer(): void
    {
        $ctx = $this->seedTransferFleet('TCL');
        $body = $this->transferBody($ctx);
        $this->cancel($ctx, $body['client_uuid'])->assertOk();

        // The delayed original, with and without the header, then with different details.
        foreach ([
            [$body, ['Idempotency-Key' => $body['client_uuid']]],
            [$body, []],
            [array_replace($body, ['amount' => '9.00']), []],
        ] as [$sent, $headers]) {
            $this->asOwnerJson($ctx, 'POST', self::URI, $sent, $headers)
                ->assertConflict()->assertJsonPath('error.code', 'transfer_cancelled');
        }

        $this->assertNoMoneyMoved($ctx);
        $this->assertDatabaseCount('idempotency_keys', 0);
        $this->assertDatabaseCount('financial_source_postings', 1);
    }

    public function test_status_lookup_reports_a_cancelled_transfer(): void
    {
        $ctx = $this->seedTransferFleet('TCS');
        $uuid = (string) Str::uuid();
        $this->cancel($ctx, $uuid)->assertOk();

        $this->asOwnerJson($ctx, 'GET', self::URI.'/'.$uuid)
            ->assertConflict()->assertJsonPath('error.code', 'transfer_cancelled');
    }

    public function test_repeating_a_cancellation_changes_nothing(): void
    {
        $ctx = $this->seedTransferFleet('TCR');
        $uuid = (string) Str::uuid();

        $first = $this->cancel($ctx, $uuid)->assertOk()->json('data');
        $second = $this->cancel($ctx, $uuid)->assertOk()->json('data');

        $this->assertSame($first, $second);
        $this->assertDatabaseCount('financial_source_postings', 1);
        $this->assertSame(1, AuditEvent::query()->where('action', 'payment_account.transfer_cancelled')->count());
    }

    public function test_cancelling_a_posted_transfer_reports_it_and_leaves_it_posted(): void
    {
        $ctx = $this->seedTransferFleet('TCP');
        $body = $this->transferBody($ctx);
        $posted = $this->postTransfer($ctx, $body)->assertCreated()->json('data.transfer');

        $this->cancel($ctx, $body['client_uuid'])->assertOk()
            ->assertJsonPath('data.state', 'posted')
            ->assertJsonPath('data.client_uuid', $body['client_uuid'])
            ->assertJsonPath('data.transfer.id', $posted['id']);

        $this->assertDatabaseCount('financial_source_postings', 1);
        $this->assertDatabaseHas('financial_source_postings', ['status' => 'posted', 'journal_entry_id' => $posted['journal_entry_id']]);
        $this->assertDatabaseMissing('audit_events', ['action' => 'payment_account.transfer_cancelled']);
        $this->assertSame('5.00', $this->paymentAccountNet($ctx['bank']));
        $this->assertEquals($posted, $this->postTransfer($ctx, $body)->assertCreated()->json('data.transfer'));
    }

    public function test_a_cancellation_blocks_only_its_own_key_and_company(): void
    {
        $a = $this->seedTransferFleet('TCKA');
        $b = $this->seedTransferFleet('TCKB');
        $body = $this->transferBody($a);
        $this->cancel($b, $body['client_uuid'])->assertOk()->assertJsonPath('data.state', 'cancelled');

        $this->postTransfer($a, $body)->assertCreated();
        $this->postTransfer($a, array_replace($body, ['client_uuid' => (string) Str::uuid()]))->assertCreated();
        // Company B cannot learn about or alter company A's transfer.
        $this->cancel($b, $body['client_uuid'])->assertOk()->assertJsonMissingPath('data.transfer');
        $this->assertDatabaseCount('payment_account_transfers', 2);
    }

    public function test_the_key_is_matched_regardless_of_letter_case(): void
    {
        $ctx = $this->seedTransferFleet('TCC');
        $body = $this->transferBody($ctx);
        $this->cancel($ctx, strtoupper($body['client_uuid']))->assertOk();

        $this->postTransfer($ctx, $body)->assertConflict()->assertJsonPath('error.code', 'transfer_cancelled');
        $this->assertNoMoneyMoved($ctx);
    }

    public function test_a_rejected_transfer_can_be_cancelled_and_stays_cancelled(): void
    {
        $ctx = $this->seedTransferFleet('TCJ');
        $body = $this->transferBody($ctx);
        $this->setPeriodStatus($ctx, AccountingPeriodStatus::Locked);
        $this->postTransfer($ctx, $body)->assertUnprocessable()->assertJsonPath('error.code', 'period_locked');

        $this->cancel($ctx, $body['client_uuid'])->assertOk()->assertJsonPath('data.state', 'cancelled');
        $this->setPeriodStatus($ctx, AccountingPeriodStatus::Open);

        $this->postTransfer($ctx, $body)->assertConflict()->assertJsonPath('error.code', 'transfer_cancelled');
        $this->assertNoMoneyMoved($ctx);
    }

    public function test_cancellation_requires_accounting_manage_and_a_uuid(): void
    {
        $ctx = $this->seedTransferFleet('TCA');
        $uri = self::URI.'/'.Str::uuid().'/cancel';

        $this->asStaffJson($ctx, 'POST', $uri)->assertForbidden();
        $this->asDriverJson($ctx, 'POST', $uri)->assertForbidden();
        $this->asOwnerJson($ctx, 'POST', self::URI.'/not-a-uuid/cancel')->assertNotFound();
        $this->assertDatabaseCount('financial_source_postings', 0);
    }

    public function test_a_failed_cancellation_leaves_the_key_open(): void
    {
        $ctx = $this->seedTransferFleet('TCF');
        $body = $this->transferBody($ctx);
        $this->failAudit = true;
        AuditEvent::creating(function (): void {
            if ($this->failAudit) {
                throw new RuntimeException('simulated audit failure');
            }
        });

        $this->cancel($ctx, $body['client_uuid'])->assertServerError();
        $this->assertDatabaseCount('financial_source_postings', 0);

        $this->failAudit = false;
        $this->postTransfer($ctx, $body)->assertCreated();
    }

    public function test_reconciliation_accepts_a_cancellation_without_a_journal(): void
    {
        $ctx = $this->seedTransferFleet('TCQ');
        $this->postTransfer($ctx, $this->transferBody($ctx))->assertCreated();
        $before = $this->asOwnerJson($ctx, 'GET', '/api/v1/accounting/reconciliation')->assertOk()->json('data');

        $this->cancel($ctx, (string) Str::uuid())->assertOk();

        $after = $this->asOwnerJson($ctx, 'GET', '/api/v1/accounting/reconciliation')->assertOk()->json('data');
        $this->assertSame($before, $after);
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function cancel(array $ctx, string $clientUuid): TestResponse
    {
        return $this->asOwnerJson($ctx, 'POST', self::URI.'/'.$clientUuid.'/cancel');
    }

    /**
     * Sends the header and body the mobile client sends.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $body
     */
    private function postTransfer(array $ctx, array $body): TestResponse
    {
        return $this->asOwnerJson($ctx, 'POST', self::URI, $body, ['Idempotency-Key' => $body['client_uuid']]);
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function setPeriodStatus(array $ctx, AccountingPeriodStatus $status): void
    {
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        $period = app(AccountingPeriodService::class)->ensureMonthlyPeriod($ctx['company']->id, now()->toDateString());
        AccountingPeriod::query()->whereKey($period->id)->update(['status' => $status->value]);
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function assertNoMoneyMoved(array $ctx): void
    {
        $this->assertDatabaseCount('payment_account_transfers', 0);
        $this->assertDatabaseCount('journal_entries', 0);
        $this->assertDatabaseCount('journal_entry_lines', 0);
        $this->assertSame(0, DB::table('financial_source_postings')->where('status', '!=', FinancialSourcePosting::STATUS_CANCELLED)->count());
        $this->assertSame('0.00', $this->paymentAccountNet($ctx['bank']));
    }
}
