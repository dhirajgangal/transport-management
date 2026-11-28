<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\DocumentStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\FinancialSourcePosting;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Accounting\Models\PaymentAccountTransfer;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class PaymentAccountTransferService
{
    private const SOURCE_TYPE = 'payment_account_transfer';

    private const PURPOSE = 'transfer';

    public function __construct(
        private readonly JournalPoster $poster,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * `client_uuid` identifies one transfer intent. Repeating it returns the transfer already posted;
     * a new value is a new transfer, even when accounts, date and amount match an earlier one.
     * Concurrent calls can deadlock or collide on a unique index; callers retry the whole transaction.
     *
     * @param  array{
     *     company_id: int,
     *     client_uuid: string,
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

            $clientUuid = (string) $data['client_uuid'];
            $existing = PaymentAccountTransfer::query()
                ->where('company_id', $companyId)
                ->where('client_uuid', $clientUuid)
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                $this->assertSameIntent($existing, $data, $amount, $actor);

                return $existing;
            }

            $from = PaymentAccount::query()->where('company_id', $companyId)->whereKey($data['from_payment_account_id'])->firstOrFail();
            $to = PaymentAccount::query()->where('company_id', $companyId)->whereKey($data['to_payment_account_id'])->firstOrFail();

            try {
                $journal = $this->poster->post([
                    'company_id' => $companyId,
                    'accounting_date' => (string) $data['transfer_date'],
                    'source_type' => self::SOURCE_TYPE,
                    'source_id' => $clientUuid,
                    'purpose' => self::PURPOSE,
                    'operation_key' => $clientUuid,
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
            } catch (AccountingException $e) {
                throw $e->errorCode === 'source_posting_cancelled' ? self::cancelled() : $e;
            }

            $transfer = PaymentAccountTransfer::query()->create([
                'company_id' => $companyId,
                'client_uuid' => $clientUuid,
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

            // Reload so the first response and a later replay have the same shape.
            return $transfer->refresh();
        });
    }

    /**
     * Closes a transfer intent so it can never post. A transfer and a cancellation insert the same
     * unique source posting key in their own transactions, so exactly one of them can commit.
     * Repeating a cancellation is safe. Callers retry a deadlock.
     *
     * @return PaymentAccountTransfer|null the transfer when it had already posted; null when cancelled
     */
    public function cancel(int $companyId, string $clientUuid, User $actor): ?PaymentAccountTransfer
    {
        try {
            DB::transaction(function () use ($companyId, $clientUuid, $actor): void {
                $posting = FinancialSourcePosting::query()->create([
                    'company_id' => $companyId,
                    'source_type' => self::SOURCE_TYPE,
                    'source_id' => $clientUuid,
                    'purpose' => self::PURPOSE,
                    'operation_key' => $clientUuid,
                    'journal_entry_id' => null,
                    'status' => FinancialSourcePosting::STATUS_CANCELLED,
                    'payload_hash' => null,
                ]);
                $this->auditLogger->log(
                    'payment_account.transfer_cancelled',
                    $actor,
                    $companyId,
                    $posting,
                    ['client_uuid' => $clientUuid],
                );
            });

            return null;
        } catch (UniqueConstraintViolationException) {
            // The key is taken: either an earlier cancellation or the posted transfer.
            if ($this->isCancelled($companyId, $clientUuid)) {
                return null;
            }

            return PaymentAccountTransfer::query()
                ->where('company_id', $companyId)
                ->where('client_uuid', $clientUuid)
                ->firstOrFail();
        }
    }

    public function isCancelled(int $companyId, string $clientUuid): bool
    {
        return FinancialSourcePosting::query()
            ->where('company_id', $companyId)
            ->where('source_type', self::SOURCE_TYPE)
            ->where('source_id', $clientUuid)
            ->where('purpose', self::PURPOSE)
            ->where('status', FinancialSourcePosting::STATUS_CANCELLED)
            ->exists();
    }

    public static function cancelled(): AccountingException
    {
        return new AccountingException(
            'This transfer was cancelled and cannot post.',
            'transfer_cancelled',
            409,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertSameIntent(PaymentAccountTransfer $existing, array $data, string $amount, User $actor): void
    {
        $same = (int) $existing->created_by === (int) $actor->id
            && (int) $existing->from_payment_account_id === (int) $data['from_payment_account_id']
            && (int) $existing->to_payment_account_id === (int) $data['to_payment_account_id']
            && DateValue::toDateString($existing->transfer_date) === (string) $data['transfer_date']
            && Money::compare(Money::toApiString($existing->amount), $amount) === 0
            && $existing->transaction_reference === ($data['transaction_reference'] ?? null)
            && $existing->notes === ($data['notes'] ?? null);

        if (! $same) {
            throw new AccountingException(
                'client_uuid was already used for a different transfer.',
                'idempotency_conflict',
                409,
            );
        }
    }
}
