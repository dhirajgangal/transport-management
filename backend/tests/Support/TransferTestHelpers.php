<?php

namespace Tests\Support;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait TransferTestHelpers
{
    /**
     * A seeded company with a cash account and a bank account, each on its own ledger account.
     *
     * @return array<string, mixed>
     */
    protected function seedTransferFleet(string $prefix): array
    {
        $ctx = $this->seedOperationalFleet($prefix);
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);

        foreach (['cash' => '1000', 'bank' => '1010'] as $type => $code) {
            $ctx[$type] = PaymentAccount::query()->create([
                'company_id' => $ctx['company']->id,
                'name' => ucfirst($type),
                'account_type' => $type,
                'gl_account_id' => Account::query()->where('company_id', $ctx['company']->id)->where('code', $code)->sole()->id,
                'currency' => 'INR',
                'status' => 'active',
                'created_by' => $ctx['owner']->id,
            ]);
        }

        return $ctx;
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    protected function transferBody(array $ctx, string $amount = '5.00'): array
    {
        return [
            'client_uuid' => (string) Str::uuid(),
            'from_payment_account_id' => $ctx['cash']->id,
            'to_payment_account_id' => $ctx['bank']->id,
            'transfer_date' => now()->toDateString(),
            'amount' => $amount,
        ];
    }

    /** Net debit on one payment account, from the journal lines that drive its statement. */
    protected function paymentAccountNet(PaymentAccount $account): string
    {
        $net = DB::table('journal_entry_lines')
            ->where('payment_account_id', $account->id)
            ->selectRaw('CAST(COALESCE(SUM(debit - credit), 0) AS DECIMAL(14,2)) AS net')
            ->value('net');

        return (string) $net;
    }
}
