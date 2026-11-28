<?php

namespace Tests\Feature\Accounting;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\Support\TransferTestHelpers;
use Tests\TestCase;

/**
 * The response shapes the mobile client relies on before it removes a saved transfer.
 * A change here changes what the client can confirm.
 */
class PaymentAccountTransferContractTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;
    use TransferTestHelpers;

    private const URI = '/api/v1/accounting/payment-account-transfers';

    public function test_every_confirmation_describes_the_transfer_in_the_same_types(): void
    {
        $ctx = $this->seedTransferFleet('TCT');
        // The client may send an amount without decimals.
        $body = $this->transferBody($ctx, '16');
        $headers = ['Idempotency-Key' => $body['client_uuid']];
        $uri = self::URI.'/'.$body['client_uuid'];

        $answers = [
            'first post' => $this->asOwnerJson($ctx, 'POST', self::URI, $body, $headers)->assertCreated(),
            'stored replay' => $this->asOwnerJson($ctx, 'POST', self::URI, $body, $headers)->assertCreated(),
        ];
        DB::table('idempotency_keys')->delete();
        $answers += [
            'replay from the row' => $this->asOwnerJson($ctx, 'POST', self::URI, $body, $headers)->assertCreated(),
            'status lookup' => $this->asOwnerJson($ctx, 'GET', $uri)->assertOk(),
            'cancel after posting' => $this->asOwnerJson($ctx, 'POST', $uri.'/cancel')->assertOk(),
        ];

        foreach ($answers as $name => $answer) {
            $transfer = $answer->json('data.transfer');
            $this->assertSame($body['client_uuid'], $transfer['client_uuid'], $name);
            $this->assertSame($ctx['company']->id, $transfer['company_id'], $name);
            $this->assertSame($ctx['cash']->id, $transfer['from_payment_account_id'], $name);
            $this->assertSame($ctx['bank']->id, $transfer['to_payment_account_id'], $name);
            $this->assertSame('16.00', $transfer['amount'], $name);
            $this->assertStringStartsWith($body['transfer_date'].'T00:00:00', $transfer['transfer_date'], $name);
        }
    }

    public function test_content_rejections_are_422_with_a_field_or_a_known_code(): void
    {
        $ctx = $this->seedTransferFleet('TCE');
        $body = $this->transferBody($ctx);

        foreach ([
            'client_uuid' => 'x',
            'from_payment_account_id' => 'x',
            'to_payment_account_id' => 'x',
            'transfer_date' => '28-11-2026',
            'amount' => 'x',
        ] as $field => $value) {
            $response = $this->send($ctx, array_replace($body, [$field => $value]))->assertUnprocessable();
            $this->assertSame([$field], array_keys($response->json('errors')), $field);
            $this->assertNull($response->json('error.code'), $field);
        }
        $this->send($ctx, array_replace($body, ['to_payment_account_id' => $ctx['cash']->id]))
            ->assertUnprocessable()->assertJsonPath('error.code', 'same_payment_account');
        $this->send($ctx, array_replace($body, ['amount' => '0']))
            ->assertUnprocessable()->assertJsonPath('error.code', 'invalid_transfer_amount');
        $this->assertDatabaseCount('payment_account_transfers', 0);
    }

    public function test_an_unauthenticated_request_is_a_401_that_writes_nothing(): void
    {
        $ctx = $this->seedTransferFleet('TCU');

        $this->postJson(self::URI, $this->transferBody($ctx), ['X-Company-Id' => (string) $ctx['company']->id])
            ->assertUnauthorized();

        $this->assertDatabaseCount('payment_account_transfers', 0);
        $this->assertDatabaseCount('financial_source_postings', 0);
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $body
     */
    private function send(array $ctx, array $body): TestResponse
    {
        return $this->asOwnerJson($ctx, 'POST', self::URI, $body);
    }
}
