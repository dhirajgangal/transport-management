<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\DocumentStatus;
use App\Domain\Accounting\Enums\PartnerCurrentTransactionType;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Accounting\Models\PartnerCurrentAccount;
use App\Domain\Accounting\Models\PartnerCurrentTransaction;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Fleet\Models\Partner;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Partner current (payable/receivable to partner) — distinct from capital equity (ADR-032).
 * GL control: 2400 Partner payable. Distribution posting remains Phase 4D.
 */
final class PartnerCurrentAccountService
{
    public function __construct(
        private readonly JournalPoster $poster,
        private readonly JournalReversalService $reversals,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function ensureAccount(int $companyId, Partner $partner, User $actor, ?string $name = null): PartnerCurrentAccount
    {
        if ((int) $partner->company_id !== $companyId) {
            throw new AccountingException('Partner not in company.', 'partner_company_mismatch', 404);
        }

        return PartnerCurrentAccount::query()->firstOrCreate(
            [
                'company_id' => $companyId,
                'partner_id' => $partner->id,
            ],
            [
                'name' => $name ?? ($partner->name.' current'),
                'status' => 'active',
                'opening_balance' => '0.00',
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ],
        );
    }

    /**
     * @param  array{
     *     company_id: int,
     *     partner_id: int,
     *     transaction_type: string,
     *     transaction_date: string,
     *     amount: string,
     *     payment_account_id?: int|null,
     *     client_uuid?: string|null,
     *     notes?: string|null
     * }  $data
     */
    public function postTransaction(array $data, User $actor): PartnerCurrentTransaction
    {
        return DB::transaction(function () use ($data, $actor) {
            $companyId = (int) $data['company_id'];
            $amount = Money::normalize((string) $data['amount']);
            if (! Money::isPositive($amount)) {
                throw new AccountingException('Current account amount must be positive.', 'invalid_current_amount', 422);
            }

            $type = PartnerCurrentTransactionType::tryFrom((string) $data['transaction_type'])
                ?? throw new AccountingException('Invalid partner current transaction type.', 'invalid_current_type', 422);

            $partner = Partner::query()->where('company_id', $companyId)->whereKey($data['partner_id'])->firstOrFail();
            $account = $this->ensureAccount($companyId, $partner, $actor);

            $paymentAccount = null;
            if (in_array($type, [PartnerCurrentTransactionType::Payment, PartnerCurrentTransactionType::Credit], true)
                && $type === PartnerCurrentTransactionType::Payment) {
                if (empty($data['payment_account_id'])) {
                    throw new AccountingException('payment_account_id is required for partner current payment.', 'payment_account_required', 422);
                }
                $paymentAccount = PaymentAccount::query()
                    ->where('company_id', $companyId)
                    ->whereKey($data['payment_account_id'])
                    ->firstOrFail();
            }
            if ($type === PartnerCurrentTransactionType::Credit && ! empty($data['payment_account_id'])) {
                $paymentAccount = PaymentAccount::query()
                    ->where('company_id', $companyId)
                    ->whereKey($data['payment_account_id'])
                    ->firstOrFail();
            }

            if (in_array($type, [PartnerCurrentTransactionType::Payment, PartnerCurrentTransactionType::Debit], true)) {
                $this->assertWithinPayable($account, $amount, $type === PartnerCurrentTransactionType::Payment
                    ? 'partner_payment_exceeds_balance' : 'partner_balance_would_be_negative');
            }

            $lines = $this->buildLines($type, $amount, $partner->id, $paymentAccount);
            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => (string) $data['transaction_date'],
                'source_type' => 'partner_current_transaction',
                'source_id' => (string) ($data['client_uuid'] ?? uniqid('pc_', true)),
                'purpose' => $type->value,
                'description' => 'Partner current '.$type->value,
                'lines' => $lines,
            ], $actor);

            $txn = PartnerCurrentTransaction::query()->create([
                'company_id' => $companyId,
                'client_uuid' => $data['client_uuid'] ?? null,
                'partner_current_account_id' => $account->id,
                'partner_id' => $partner->id,
                'transaction_type' => $type,
                'transaction_date' => $data['transaction_date'],
                'amount' => $amount,
                'payment_account_id' => $paymentAccount?->id,
                'status' => DocumentStatus::Posted,
                'journal_entry_id' => $journal->id,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            if ($type === PartnerCurrentTransactionType::Opening) {
                $account->opening_balance = $amount;
                $account->opening_balance_date = $data['transaction_date'];
                $account->opening_posted = true;
                $account->updated_by = $actor->id;
                $account->save();
            }

            $this->auditLogger->log('partner_current.posted', $actor, $companyId, $txn);

            return $txn->fresh();
        });
    }

    /**
     * @return array{account_id: int, partner_id: int, balance: string, lines: list<array<string, mixed>>}
     */
    public function statement(int $companyId, int $accountId): array
    {
        $account = PartnerCurrentAccount::query()
            ->where('company_id', $companyId)
            ->whereKey($accountId)
            ->firstOrFail();

        $txns = PartnerCurrentTransaction::query()
            ->where('partner_current_account_id', $account->id)
            ->where('status', DocumentStatus::Posted)
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get();

        // Credit balance = company owes partner (liability).
        $balance = '0.00';
        $lines = [];
        foreach ($txns as $txn) {
            $amt = Money::toApiString($txn->amount);
            $signed = match ($txn->transaction_type) {
                PartnerCurrentTransactionType::Credit,
                PartnerCurrentTransactionType::Opening => $amt,
                PartnerCurrentTransactionType::Debit,
                PartnerCurrentTransactionType::Payment => Money::subtract('0.00', $amt),
                PartnerCurrentTransactionType::Adjustment => $amt,
            };
            $balance = Money::add($balance, $signed);
            $lines[] = [
                'id' => $txn->id,
                'date' => DateValue::toDateString($txn->transaction_date),
                'type' => $txn->transaction_type->value,
                'amount' => $amt,
                'signed_amount' => $signed,
                'running_balance' => $balance,
            ];
        }

        return [
            'account_id' => $account->id,
            'partner_id' => $account->partner_id,
            'balance' => $balance,
            'lines' => $lines,
        ];
    }

    public function reverse(PartnerCurrentTransaction $txn, string $reason, User $actor): PartnerCurrentTransaction
    {
        return DB::transaction(function () use ($txn, $reason, $actor) {
            $locked = PartnerCurrentTransaction::query()->whereKey($txn->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === DocumentStatus::Reversed) {
                throw new AccountingException('Already reversed.', 'already_reversed', 422);
            }

            // Taking back money the company owed is refused once it has been paid out.
            if (! in_array($locked->transaction_type, [PartnerCurrentTransactionType::Payment, PartnerCurrentTransactionType::Debit], true)) {
                $this->assertWithinPayable(
                    PartnerCurrentAccount::query()->findOrFail($locked->partner_current_account_id),
                    Money::toApiString($locked->amount),
                    'partner_balance_would_be_negative',
                );
            }

            $journal = JournalEntry::query()->whereKey($locked->journal_entry_id)->firstOrFail();
            $reversal = $this->reversals->reverse($journal, $reason, $actor);

            $locked->status = DocumentStatus::Reversed;
            $locked->reversed_by_journal_entry_id = $reversal->id;
            $locked->reversal_reason = $reason;
            $locked->updated_by = $actor->id;
            $locked->save();

            $this->auditLogger->log('partner_current.reversed', $actor, (int) $locked->company_id, $locked, [
                'reason' => $reason,
            ]);

            return $locked->fresh();
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildLines(
        PartnerCurrentTransactionType $type,
        string $amount,
        int $partnerId,
        ?PaymentAccount $paymentAccount,
    ): array {
        return match ($type) {
            PartnerCurrentTransactionType::Opening => [
                ['account_code' => '3000', 'debit' => $amount, 'partner_id' => $partnerId],
                ['account_code' => '2400', 'credit' => $amount, 'partner_id' => $partnerId],
            ],
            PartnerCurrentTransactionType::Credit => $paymentAccount !== null
                ? [
                    [
                        'account_id' => $paymentAccount->gl_account_id,
                        'debit' => $amount,
                        'payment_account_id' => $paymentAccount->id,
                        'partner_id' => $partnerId,
                    ],
                    ['account_code' => '2400', 'credit' => $amount, 'partner_id' => $partnerId],
                ]
                : [
                    ['account_code' => '3000', 'debit' => $amount, 'partner_id' => $partnerId],
                    ['account_code' => '2400', 'credit' => $amount, 'partner_id' => $partnerId],
                ],
            PartnerCurrentTransactionType::Debit => [
                ['account_code' => '2400', 'debit' => $amount, 'partner_id' => $partnerId],
                ['account_code' => '3000', 'credit' => $amount, 'partner_id' => $partnerId],
            ],
            PartnerCurrentTransactionType::Payment => [
                ['account_code' => '2400', 'debit' => $amount, 'partner_id' => $partnerId],
                [
                    'account_id' => $paymentAccount->gl_account_id,
                    'credit' => $amount,
                    'payment_account_id' => $paymentAccount->id,
                    'partner_id' => $partnerId,
                ],
            ],
            PartnerCurrentTransactionType::Adjustment => [
                ['account_code' => '3000', 'debit' => $amount, 'partner_id' => $partnerId],
                ['account_code' => '2400', 'credit' => $amount, 'partner_id' => $partnerId],
            ],
        };
    }

    /**
     * The account row is locked first, so concurrent payments queue and each one sees the
     * payments committed before it.
     */
    private function assertWithinPayable(PartnerCurrentAccount $account, string $amount, string $code): void
    {
        PartnerCurrentAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();

        $payable = '0.00';
        $posted = PartnerCurrentTransaction::query()
            ->where('company_id', $account->company_id)
            ->where('partner_current_account_id', $account->id)
            ->where('status', DocumentStatus::Posted)
            ->lockForUpdate()
            ->get(['transaction_type', 'amount']);
        foreach ($posted as $row) {
            $value = Money::toApiString($row->amount);
            $payable = in_array($row->transaction_type, [PartnerCurrentTransactionType::Debit, PartnerCurrentTransactionType::Payment], true)
                ? Money::subtract($payable, $value)
                : Money::add($payable, $value);
        }

        if (Money::compare($amount, $payable) === 1) {
            throw new AccountingException('This exceeds the balance payable to the partner.', $code, 422);
        }
    }
}
