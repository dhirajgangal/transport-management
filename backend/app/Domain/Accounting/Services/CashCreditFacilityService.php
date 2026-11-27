<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\CashCreditTransactionType;
use App\Domain\Accounting\Enums\DocumentStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\CashCreditFacility;
use App\Domain\Accounting\Models\CashCreditTransaction;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehicleGroup;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cash Credit (CC) revolving facility — distinct from term loans/EMI.
 * Drawdowns are not revenue; principal repayments are not expenses;
 * only actual approved interest hits P&amp;L (5310) once.
 */
final class CashCreditFacilityService
{
    public function __construct(
        private readonly JournalPoster $poster,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): CashCreditFacility
    {
        $companyId = (int) $data['company_id'];
        if (! empty($data['vehicle_id'])) {
            Vehicle::query()->where('company_id', $companyId)->whereKey($data['vehicle_id'])->firstOrFail();
        }
        if (! empty($data['vehicle_group_id'])) {
            VehicleGroup::query()->where('company_id', $companyId)->whereKey($data['vehicle_group_id'])->firstOrFail();
        }

        $limit = Money::normalize((string) $data['credit_limit']);
        $opening = Money::normalize((string) ($data['opening_utilized_balance'] ?? '0.00'));
        if (Money::compare($opening, $limit) > 0) {
            throw new AccountingException('Opening utilized cannot exceed credit limit.', 'cc_opening_exceeds_limit');
        }

        $facility = CashCreditFacility::query()->create([
            'company_id' => $companyId,
            'name' => $data['name'],
            'lender_name' => $data['lender_name'],
            'facility_reference' => $data['facility_reference'] ?? null,
            'vehicle_id' => $data['vehicle_id'] ?? null,
            'vehicle_group_id' => $data['vehicle_group_id'] ?? null,
            'credit_limit' => $limit,
            'opening_utilized_balance' => $opening,
            'opening_balance_date' => $data['opening_balance_date'] ?? null,
            'opening_posted' => false,
            'outstanding_utilized' => $opening,
            'status' => 'active',
            'notes' => $data['notes'] ?? null,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);

        $this->auditLogger->log('cash_credit.created', $actor, $companyId, $facility);

        return $facility;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function drawdown(int $companyId, int $facilityId, array $data, User $actor): CashCreditTransaction
    {
        return DB::transaction(function () use ($companyId, $facilityId, $data, $actor) {
            $facility = $this->lockFacility($companyId, $facilityId);
            $amount = Money::normalize((string) $data['amount']);
            $this->assertPositive($amount);
            $newUtilized = Money::add(Money::toApiString($facility->outstanding_utilized), $amount);
            if (Money::compare($newUtilized, Money::toApiString($facility->credit_limit)) > 0) {
                throw new AccountingException('Drawdown would exceed credit limit.', 'cc_limit_exceeded');
            }

            $paymentAccount = $this->paymentAccount($companyId, (int) $data['payment_account_id']);
            $sourceId = (string) ($data['client_uuid'] ?? 'cc_draw_'.Str::uuid());
            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => (string) $data['transaction_date'],
                'source_type' => 'cash_credit_transaction',
                'source_id' => $sourceId,
                'purpose' => 'drawdown',
                'description' => 'Cash credit drawdown',
                'lines' => [
                    [
                        'account_id' => $paymentAccount->gl_account_id,
                        'debit' => $amount,
                        'payment_account_id' => $paymentAccount->id,
                        'vehicle_id' => $facility->vehicle_id,
                    ],
                    [
                        'account_code' => '2510',
                        'credit' => $amount,
                        'vehicle_id' => $facility->vehicle_id,
                    ],
                ],
            ], $actor);

            $facility->forceFill([
                'outstanding_utilized' => $newUtilized,
                'updated_by' => $actor->id,
            ])->save();

            return $this->storeTxn($facility, CashCreditTransactionType::Drawdown, $data, $amount, $paymentAccount->id, $journal->id, $actor);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function repayPrincipal(int $companyId, int $facilityId, array $data, User $actor): CashCreditTransaction
    {
        return DB::transaction(function () use ($companyId, $facilityId, $data, $actor) {
            $facility = $this->lockFacility($companyId, $facilityId);
            $amount = Money::normalize((string) $data['amount']);
            $this->assertPositive($amount);
            $outstanding = Money::toApiString($facility->outstanding_utilized);
            if (Money::compare($amount, $outstanding) > 0) {
                throw new AccountingException('Principal repayment exceeds outstanding utilized.', 'cc_repay_exceeds_utilized');
            }

            $paymentAccount = $this->paymentAccount($companyId, (int) $data['payment_account_id']);
            $sourceId = (string) ($data['client_uuid'] ?? 'cc_repay_'.Str::uuid());
            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => (string) $data['transaction_date'],
                'source_type' => 'cash_credit_transaction',
                'source_id' => $sourceId,
                'purpose' => 'principal_repayment',
                'description' => 'Cash credit principal repayment',
                'lines' => [
                    [
                        'account_code' => '2510',
                        'debit' => $amount,
                        'vehicle_id' => $facility->vehicle_id,
                    ],
                    [
                        'account_id' => $paymentAccount->gl_account_id,
                        'credit' => $amount,
                        'payment_account_id' => $paymentAccount->id,
                        'vehicle_id' => $facility->vehicle_id,
                    ],
                ],
            ], $actor);

            $facility->forceFill([
                'outstanding_utilized' => Money::subtract($outstanding, $amount),
                'updated_by' => $actor->id,
            ])->save();

            return $this->storeTxn($facility, CashCreditTransactionType::PrincipalRepayment, $data, $amount, $paymentAccount->id, $journal->id, $actor);
        });
    }

    /**
     * Actual approved CC interest — expense once (5310). Never invent rates.
     *
     * settlement_mode:
     * - pay_cash: Dr 5310 / Cr bank (utilized unchanged)
     * - charge_to_facility: Dr 5310 / Cr 2510 (increases utilized)
     *
     * @param  array<string, mixed>  $data
     */
    public function postInterest(int $companyId, int $facilityId, array $data, User $actor): CashCreditTransaction
    {
        return DB::transaction(function () use ($companyId, $facilityId, $data, $actor) {
            $facility = $this->lockFacility($companyId, $facilityId);
            $amount = Money::normalize((string) $data['amount']);
            $this->assertPositive($amount);
            $mode = (string) ($data['settlement_mode'] ?? 'pay_cash');
            $paymentAccountId = null;
            $lines = [
                [
                    'account_code' => '5310',
                    'debit' => $amount,
                    'vehicle_id' => $facility->vehicle_id,
                ],
            ];

            if ($mode === 'charge_to_facility') {
                $newUtilized = Money::add(Money::toApiString($facility->outstanding_utilized), $amount);
                if (Money::compare($newUtilized, Money::toApiString($facility->credit_limit)) > 0) {
                    throw new AccountingException('Interest charge would exceed credit limit.', 'cc_limit_exceeded');
                }
                $lines[] = [
                    'account_code' => '2510',
                    'credit' => $amount,
                    'vehicle_id' => $facility->vehicle_id,
                ];
                $type = CashCreditTransactionType::InterestCharge;
                $purpose = 'interest_charge';
            } else {
                $paymentAccount = $this->paymentAccount($companyId, (int) $data['payment_account_id']);
                $paymentAccountId = $paymentAccount->id;
                $lines[] = [
                    'account_id' => $paymentAccount->gl_account_id,
                    'credit' => $amount,
                    'payment_account_id' => $paymentAccount->id,
                    'vehicle_id' => $facility->vehicle_id,
                ];
                $type = CashCreditTransactionType::InterestPayment;
                $purpose = 'interest_payment';
            }

            $sourceId = (string) ($data['client_uuid'] ?? 'cc_int_'.Str::uuid());
            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => (string) $data['transaction_date'],
                'source_type' => 'cash_credit_transaction',
                'source_id' => $sourceId,
                'purpose' => $purpose,
                'description' => 'Cash credit interest',
                'lines' => $lines,
            ], $actor);

            if ($mode === 'charge_to_facility') {
                $facility->forceFill([
                    'outstanding_utilized' => Money::add(Money::toApiString($facility->outstanding_utilized), $amount),
                    'updated_by' => $actor->id,
                ])->save();
            }

            return $this->storeTxn($facility, $type, $data, $amount, $paymentAccountId, $journal->id, $actor);
        });
    }

    /**
     * @return array{facility: CashCreditFacility, available_credit: string|null, transactions: list<array<string, mixed>>}
     */
    public function statement(int $companyId, int $facilityId): array
    {
        $facility = CashCreditFacility::query()->where('company_id', $companyId)->whereKey($facilityId)->firstOrFail();
        $available = Money::subtract(
            Money::toApiString($facility->credit_limit),
            Money::toApiString($facility->outstanding_utilized),
        );
        $rows = CashCreditTransaction::query()
            ->where('cash_credit_facility_id', $facility->id)
            ->where('status', DocumentStatus::Posted->value)
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get()
            ->map(static function (CashCreditTransaction $t): array {
                $date = $t->getAttribute('transaction_date');

                return [
                    'id' => $t->id,
                    'type' => $t->transaction_type->value,
                    'date' => $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : (is_string($date) ? $date : null),
                    'amount' => Money::toApiString($t->amount),
                    'journal_entry_id' => $t->journal_entry_id,
                ];
            })
            ->all();

        return [
            'facility' => $facility,
            'available_credit' => $available,
            'transactions' => $rows,
        ];
    }

    private function lockFacility(int $companyId, int $facilityId): CashCreditFacility
    {
        return CashCreditFacility::query()
            ->where('company_id', $companyId)
            ->whereKey($facilityId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function paymentAccount(int $companyId, int $id): PaymentAccount
    {
        return PaymentAccount::query()->where('company_id', $companyId)->whereKey($id)->firstOrFail();
    }

    private function assertPositive(string $amount): void
    {
        if (! Money::isPositive($amount)) {
            throw new AccountingException('Amount must be positive.', 'invalid_cc_amount');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function storeTxn(
        CashCreditFacility $facility,
        CashCreditTransactionType $type,
        array $data,
        string $amount,
        ?int $paymentAccountId,
        int $journalId,
        User $actor,
    ): CashCreditTransaction {
        $txn = CashCreditTransaction::query()->create([
            'company_id' => $facility->company_id,
            'client_uuid' => $data['client_uuid'] ?? null,
            'cash_credit_facility_id' => $facility->id,
            'transaction_type' => $type,
            'transaction_date' => $data['transaction_date'],
            'amount' => $amount,
            'payment_account_id' => $paymentAccountId,
            'status' => DocumentStatus::Posted->value,
            'journal_entry_id' => $journalId,
            'notes' => $data['notes'] ?? null,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);
        $this->auditLogger->log('cash_credit.'.$type->value, $actor, (int) $facility->company_id, $txn);

        return $txn;
    }
}
