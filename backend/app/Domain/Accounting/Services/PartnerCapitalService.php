<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\CapitalTransactionType;
use App\Domain\Accounting\Enums\DocumentStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\CapitalTransaction;
use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Accounting\Models\PartnerCapitalAccount;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Fleet\Models\Partner;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class PartnerCapitalService
{
    public function __construct(
        private readonly JournalPoster $poster,
        private readonly JournalReversalService $reversals,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function ensureAccount(int $companyId, Partner $partner, ?int $vehicleId, User $actor, ?string $name = null): PartnerCapitalAccount
    {
        if ((int) $partner->company_id !== $companyId) {
            throw new AccountingException('Partner not in company.', 'partner_company_mismatch', 404);
        }
        if ($vehicleId !== null) {
            Vehicle::query()->where('company_id', $companyId)->whereKey($vehicleId)->firstOrFail();
        }

        $scopeKey = $vehicleId ? 'v'.$vehicleId : 'general';

        return PartnerCapitalAccount::query()->firstOrCreate(
            [
                'company_id' => $companyId,
                'partner_id' => $partner->id,
                'scope_key' => $scopeKey,
            ],
            [
                'vehicle_id' => $vehicleId,
                'name' => $name ?? ($partner->name.' capital'),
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
     *     vehicle_id?: int|null,
     *     transaction_type: string,
     *     transaction_date: string,
     *     amount: string,
     *     payment_account_id?: int|null,
     *     client_uuid?: string|null,
     *     notes?: string|null
     * }  $data
     */
    public function postTransaction(array $data, User $actor): CapitalTransaction
    {
        return DB::transaction(function () use ($data, $actor) {
            $companyId = (int) $data['company_id'];
            $amount = Money::normalize((string) $data['amount']);
            if (! Money::isPositive($amount)) {
                throw new AccountingException('Capital amount must be positive.', 'invalid_capital_amount', 422);
            }

            $type = CapitalTransactionType::tryFrom((string) $data['transaction_type'])
                ?? throw new AccountingException('Invalid capital transaction type.', 'invalid_capital_type', 422);

            $partner = Partner::query()->where('company_id', $companyId)->whereKey($data['partner_id'])->firstOrFail();
            $account = $this->ensureAccount($companyId, $partner, $data['vehicle_id'] ?? null, $actor);

            $paymentAccount = null;
            if (in_array($type, [CapitalTransactionType::Contribution, CapitalTransactionType::Withdrawal], true)) {
                if (empty($data['payment_account_id'])) {
                    throw new AccountingException('payment_account_id is required for contribution/withdrawal.', 'payment_account_required', 422);
                }
                $paymentAccount = PaymentAccount::query()
                    ->where('company_id', $companyId)
                    ->whereKey($data['payment_account_id'])
                    ->firstOrFail();
            }

            $lines = $this->buildLines($type, $amount, $partner->id, $account->vehicle_id, $paymentAccount);
            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => (string) $data['transaction_date'],
                'source_type' => 'capital_transaction',
                'source_id' => (string) ($data['client_uuid'] ?? uniqid('cap_', true)),
                'purpose' => $type->value,
                'description' => 'Partner capital '.$type->value,
                'lines' => $lines,
            ], $actor);

            $txn = CapitalTransaction::query()->create([
                'company_id' => $companyId,
                'client_uuid' => $data['client_uuid'] ?? null,
                'partner_capital_account_id' => $account->id,
                'partner_id' => $partner->id,
                'vehicle_id' => $account->vehicle_id,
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

            if ($type === CapitalTransactionType::Opening) {
                $account->opening_balance = $amount;
                $account->opening_balance_date = $data['transaction_date'];
                $account->opening_posted = true;
                $account->updated_by = $actor->id;
                $account->save();
            }

            $this->auditLogger->log('capital_transaction.posted', $actor, $companyId, $txn);

            return $txn->fresh();
        });
    }

    /**
     * @return array{account_id: int, partner_id: int, vehicle_id: int|null, balance: string, lines: list<array<string, mixed>>}
     */
    public function statement(int $companyId, int $capitalAccountId): array
    {
        $account = PartnerCapitalAccount::query()
            ->where('company_id', $companyId)
            ->whereKey($capitalAccountId)
            ->firstOrFail();

        $txns = CapitalTransaction::query()
            ->where('partner_capital_account_id', $account->id)
            ->where('status', DocumentStatus::Posted)
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get();

        $balance = '0.00';
        $lines = [];
        foreach ($txns as $txn) {
            $amt = Money::toApiString($txn->amount);
            $signed = match ($txn->transaction_type) {
                CapitalTransactionType::Contribution, CapitalTransactionType::Opening => $amt,
                CapitalTransactionType::Withdrawal => Money::subtract('0.00', $amt),
                CapitalTransactionType::Adjustment => $amt, // signed via notes/policy; positive increases capital
            };
            $balance = Money::add($balance, $signed);
            $lines[] = [
                'id' => $txn->id,
                'date' => DateValue::toDateString($txn->transaction_date),
                'type' => $txn->transaction_type->value,
                'amount' => $amt,
                'signed_amount' => $signed,
                'running_balance' => $balance,
                'journal_entry_id' => $txn->journal_entry_id,
            ];
        }

        return [
            'account_id' => $account->id,
            'partner_id' => $account->partner_id,
            'vehicle_id' => $account->vehicle_id,
            'balance' => $balance,
            'lines' => $lines,
        ];
    }

    public function reverse(CapitalTransaction $txn, string $reason, User $actor): CapitalTransaction
    {
        return DB::transaction(function () use ($txn, $reason, $actor) {
            $locked = CapitalTransaction::query()->whereKey($txn->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === DocumentStatus::Reversed) {
                throw new AccountingException('Capital transaction already reversed.', 'already_reversed', 422);
            }
            if ($locked->journal_entry_id === null) {
                throw new AccountingException('Missing journal for reverse.', 'missing_journal', 422);
            }

            $journal = JournalEntry::query()
                ->whereKey($locked->journal_entry_id)
                ->firstOrFail();
            $reversal = $this->reversals->reverse($journal, $reason, $actor);

            $locked->status = DocumentStatus::Reversed;
            $locked->reversed_by_journal_entry_id = $reversal->id;
            $locked->reversal_reason = $reason;
            $locked->updated_by = $actor->id;
            $locked->save();

            $this->auditLogger->log('capital_transaction.reversed', $actor, (int) $locked->company_id, $locked, [
                'reason' => $reason,
            ]);

            return $locked->fresh();
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildLines(
        CapitalTransactionType $type,
        string $amount,
        int $partnerId,
        ?int $vehicleId,
        ?PaymentAccount $paymentAccount,
    ): array {
        return match ($type) {
            CapitalTransactionType::Contribution => [
                [
                    'account_id' => $paymentAccount->gl_account_id,
                    'debit' => $amount,
                    'payment_account_id' => $paymentAccount->id,
                    'partner_id' => $partnerId,
                    'vehicle_id' => $vehicleId,
                ],
                [
                    'account_code' => '3100',
                    'credit' => $amount,
                    'partner_id' => $partnerId,
                    'vehicle_id' => $vehicleId,
                ],
            ],
            CapitalTransactionType::Withdrawal => [
                [
                    'account_code' => '3100',
                    'debit' => $amount,
                    'partner_id' => $partnerId,
                    'vehicle_id' => $vehicleId,
                ],
                [
                    'account_id' => $paymentAccount->gl_account_id,
                    'credit' => $amount,
                    'payment_account_id' => $paymentAccount->id,
                    'partner_id' => $partnerId,
                    'vehicle_id' => $vehicleId,
                ],
            ],
            CapitalTransactionType::Opening => [
                [
                    'account_code' => '3000',
                    'debit' => $amount,
                    'partner_id' => $partnerId,
                    'vehicle_id' => $vehicleId,
                ],
                [
                    'account_code' => '3100',
                    'credit' => $amount,
                    'partner_id' => $partnerId,
                    'vehicle_id' => $vehicleId,
                ],
            ],
            CapitalTransactionType::Adjustment => [
                [
                    'account_code' => '3000',
                    'debit' => $amount,
                    'partner_id' => $partnerId,
                    'vehicle_id' => $vehicleId,
                ],
                [
                    'account_code' => '3100',
                    'credit' => $amount,
                    'partner_id' => $partnerId,
                    'vehicle_id' => $vehicleId,
                ],
            ],
        };
    }
}
