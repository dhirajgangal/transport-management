<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\DocumentStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Accounting\Models\PaymentAccountTransfer;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class PaymentAccountTransferService
{
    public function __construct(
        private readonly JournalPoster $poster,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     company_id: int,
     *     from_payment_account_id: int,
     *     to_payment_account_id: int,
     *     transfer_date: string,
     *     amount: string,
     *     transaction_reference?: string|null,
     *     notes?: string|null
     * }  $data
     */
    public function transfer(array $data, User $actor): PaymentAccountTransfer
    {
        return DB::transaction(function () use ($data, $actor) {
            $companyId = (int) $data['company_id'];
            $amount = Money::normalize((string) $data['amount']);
            if (! Money::isPositive($amount)) {
                throw new AccountingException('Transfer amount must be positive.', 'invalid_transfer_amount', 422);
            }
            if ((int) $data['from_payment_account_id'] === (int) $data['to_payment_account_id']) {
                throw new AccountingException('Source and destination payment accounts must differ.', 'same_payment_account', 422);
            }

            $from = PaymentAccount::query()->where('company_id', $companyId)->whereKey($data['from_payment_account_id'])->firstOrFail();
            $to = PaymentAccount::query()->where('company_id', $companyId)->whereKey($data['to_payment_account_id'])->firstOrFail();

            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => (string) $data['transfer_date'],
                'source_type' => 'payment_account_transfer',
                'source_id' => $from->id.'-'.$to->id.'-'.$data['transfer_date'].'-'.$amount,
                'purpose' => 'transfer',
                'description' => 'Transfer '.$from->name.' → '.$to->name,
                'lines' => [
                    [
                        'account_id' => $to->gl_account_id,
                        'debit' => $amount,
                        'payment_account_id' => $to->id,
                        'description' => 'Transfer in',
                    ],
                    [
                        'account_id' => $from->gl_account_id,
                        'credit' => $amount,
                        'payment_account_id' => $from->id,
                        'description' => 'Transfer out',
                    ],
                ],
            ], $actor);

            $transfer = PaymentAccountTransfer::query()->create([
                'company_id' => $companyId,
                'from_payment_account_id' => $from->id,
                'to_payment_account_id' => $to->id,
                'transfer_date' => $data['transfer_date'],
                'amount' => $amount,
                'status' => DocumentStatus::Posted,
                'journal_entry_id' => $journal->id,
                'transaction_reference' => $data['transaction_reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            $this->auditLogger->log('payment_account.transferred', $actor, $companyId, $transfer);

            return $transfer;
        });
    }
}
