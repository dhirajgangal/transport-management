<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\DocumentStatus;
use App\Domain\Accounting\Enums\LoanPaymentBreakdownStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\LoanPayment;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Accounting\Models\VehicleLoan;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class VehicleLoanService
{
    public function __construct(
        private readonly JournalPoster $poster,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createLoan(array $data, User $actor): VehicleLoan
    {
        $companyId = (int) $data['company_id'];
        $principal = Money::normalize((string) $data['original_principal']);
        $opening = Money::normalize((string) ($data['opening_outstanding_principal'] ?? $principal));

        Vehicle::query()->where('company_id', $companyId)->whereKey($data['vehicle_id'])->firstOrFail();

        $loan = VehicleLoan::query()->create([
            'company_id' => $companyId,
            'uuid' => (string) Str::uuid(),
            'vehicle_id' => $data['vehicle_id'],
            'lender_name' => $data['lender_name'],
            'loan_reference' => $data['loan_reference'] ?? null,
            'start_date' => $data['start_date'],
            'maturity_date' => $data['maturity_date'] ?? null,
            'original_principal' => $principal,
            'opening_outstanding_principal' => $opening,
            'outstanding_principal' => $opening,
            'interest_rate_percent' => $data['interest_rate_percent'] ?? null,
            'emi_amount' => isset($data['emi_amount']) ? Money::normalize((string) $data['emi_amount']) : null,
            'installment_frequency' => $data['installment_frequency'] ?? null,
            'total_installments' => $data['total_installments'] ?? null,
            'status' => 'active',
            'terms_complete' => (bool) ($data['terms_complete'] ?? false),
            'notes' => $data['notes'] ?? null,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);

        $this->auditLogger->log('vehicle_loan.created', $actor, $companyId, $loan);

        return $loan;
    }

    /**
     * Record loan disbursement into company bank/cash (Dr Bank, Cr Loan liability).
     *
     * @param  array<string, mixed>  $data
     */
    public function postDisbursement(int $companyId, int $loanId, array $data, User $actor): LoanPayment
    {
        return DB::transaction(function () use ($companyId, $loanId, $data, $actor) {
            /** @var VehicleLoan $loan */
            $loan = VehicleLoan::query()->where('company_id', $companyId)->whereKey($loanId)->lockForUpdate()->firstOrFail();
            $amount = Money::normalize((string) $data['amount']);
            if (! Money::isPositive($amount)) {
                throw new AccountingException('Disbursement amount must be positive.', 'invalid_loan_amount');
            }

            $paymentAccount = PaymentAccount::query()
                ->where('company_id', $companyId)
                ->whereKey($data['payment_account_id'])
                ->firstOrFail();

            $sourceId = (string) ($data['client_uuid'] ?? 'loan_disburse_'.$loan->id);
            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => (string) $data['payment_date'],
                'source_type' => 'loan_disbursement',
                'source_id' => $sourceId,
                'purpose' => 'disburse',
                'description' => 'Vehicle loan disbursement',
                'lines' => [
                    [
                        'account_id' => $paymentAccount->gl_account_id,
                        'debit' => $amount,
                        'credit' => null,
                        'vehicle_id' => $loan->vehicle_id,
                        'payment_account_id' => $paymentAccount->id,
                    ],
                    [
                        'account_code' => '2500',
                        'debit' => null,
                        'credit' => $amount,
                        'vehicle_id' => $loan->vehicle_id,
                    ],
                ],
            ], $actor);

            $payment = LoanPayment::query()->create([
                'company_id' => $companyId,
                'client_uuid' => $data['client_uuid'] ?? null,
                'vehicle_loan_id' => $loan->id,
                'payment_date' => $data['payment_date'],
                'amount' => $amount,
                'principal_amount' => $amount,
                'interest_amount' => '0.00',
                'breakdown_status' => LoanPaymentBreakdownStatus::Complete,
                'funding_source' => 'disbursement',
                'payment_account_id' => $paymentAccount->id,
                'status' => DocumentStatus::Posted->value,
                'journal_entry_id' => $journal->id,
                'notes' => $data['notes'] ?? 'Loan disbursement',
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            return $payment;
        });
    }

    /**
     * EMI payment with required principal/interest breakdown for posting.
     *
     * @param  array<string, mixed>  $data
     */
    public function postEmiPayment(int $companyId, int $loanId, array $data, User $actor): LoanPayment
    {
        $amount = Money::normalize((string) $data['amount']);
        $hasPrincipal = array_key_exists('principal_amount', $data) && $data['principal_amount'] !== null && $data['principal_amount'] !== '';
        $hasInterest = array_key_exists('interest_amount', $data) && $data['interest_amount'] !== null && $data['interest_amount'] !== '';

        if (! $hasPrincipal || ! $hasInterest) {
            // Persist evidence outside a failing transaction so DR-A08 pending state survives.
            $loan = VehicleLoan::query()->where('company_id', $companyId)->whereKey($loanId)->firstOrFail();
            LoanPayment::query()->create([
                'company_id' => $companyId,
                'client_uuid' => $data['client_uuid'] ?? null,
                'vehicle_loan_id' => $loan->id,
                'loan_installment_id' => $data['loan_installment_id'] ?? null,
                'payment_date' => $data['payment_date'],
                'amount' => $amount,
                'principal_amount' => null,
                'interest_amount' => null,
                'breakdown_status' => LoanPaymentBreakdownStatus::Pending,
                'funding_source' => $data['funding_source'] ?? 'company',
                'partner_id' => $data['partner_id'] ?? null,
                'partner_funding_classification' => $data['partner_funding_classification'] ?? null,
                'payment_account_id' => $data['payment_account_id'] ?? null,
                'payment_reference' => $data['payment_reference'] ?? null,
                'status' => 'pending',
                'notes' => $data['notes'] ?? 'EMI evidence without principal/interest breakdown',
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            throw new AccountingException(
                'EMI principal/interest breakdown required before journal posting (DR-A08). Payment evidence preserved.',
                'loan_breakdown_pending',
            );
        }

        return DB::transaction(function () use ($companyId, $loanId, $data, $actor, $amount) {
            /** @var VehicleLoan $loan */
            $loan = VehicleLoan::query()->where('company_id', $companyId)->whereKey($loanId)->lockForUpdate()->firstOrFail();

            $principal = Money::normalize((string) $data['principal_amount']);
            $interest = Money::normalize((string) $data['interest_amount']);
            $fee = isset($data['fee_amount']) ? Money::normalize((string) $data['fee_amount']) : '0.00';
            $components = Money::add($principal, $interest, $fee);
            if (Money::compare($components, $amount) !== 0) {
                throw new AccountingException('Principal + interest + fee must equal payment amount.', 'loan_breakdown_mismatch');
            }

            if (($data['funding_source'] ?? 'company') === 'partner') {
                if (empty($data['partner_funding_classification'])) {
                    throw new AccountingException(
                        'Partner-paid EMI requires approved funding classification.',
                        'partner_funding_classification_required',
                    );
                }
            }

            $paymentAccount = PaymentAccount::query()
                ->where('company_id', $companyId)
                ->whereKey($data['payment_account_id'])
                ->firstOrFail();

            $lines = [];
            if (Money::isPositive($principal) || Money::compare($principal, '0.00') === 0) {
                if (! Money::isZero($principal)) {
                    $lines[] = [
                        'account_code' => '2500',
                        'debit' => $principal,
                        'credit' => null,
                        'vehicle_id' => $loan->vehicle_id,
                    ];
                }
            }
            if (! Money::isZero($interest)) {
                $lines[] = [
                    'account_code' => '5300',
                    'debit' => $interest,
                    'credit' => null,
                    'vehicle_id' => $loan->vehicle_id,
                ];
            }
            if (! Money::isZero($fee)) {
                $lines[] = [
                    'account_code' => '5900',
                    'debit' => $fee,
                    'credit' => null,
                    'vehicle_id' => $loan->vehicle_id,
                ];
            }
            $lines[] = [
                'account_id' => $paymentAccount->gl_account_id,
                'debit' => null,
                'credit' => $amount,
                'vehicle_id' => $loan->vehicle_id,
                'payment_account_id' => $paymentAccount->id,
            ];

            $sourceId = (string) ($data['client_uuid'] ?? 'loan_emi_'.$loan->id.'_'.Str::uuid());
            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => (string) $data['payment_date'],
                'source_type' => 'loan_payment',
                'source_id' => $sourceId,
                'purpose' => 'emi',
                'description' => 'Vehicle loan EMI payment',
                'lines' => $lines,
            ], $actor);

            $payment = LoanPayment::query()->create([
                'company_id' => $companyId,
                'client_uuid' => $data['client_uuid'] ?? null,
                'vehicle_loan_id' => $loan->id,
                'loan_installment_id' => $data['loan_installment_id'] ?? null,
                'payment_date' => $data['payment_date'],
                'amount' => $amount,
                'principal_amount' => $principal,
                'interest_amount' => $interest,
                'fee_amount' => $fee,
                'breakdown_status' => LoanPaymentBreakdownStatus::Complete,
                'funding_source' => $data['funding_source'] ?? 'company',
                'partner_id' => $data['partner_id'] ?? null,
                'partner_funding_classification' => $data['partner_funding_classification'] ?? null,
                'payment_account_id' => $paymentAccount->id,
                'payment_reference' => $data['payment_reference'] ?? null,
                'status' => DocumentStatus::Posted->value,
                'journal_entry_id' => $journal->id,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            if (! Money::isZero($principal)) {
                $loan->outstanding_principal = Money::subtract(
                    Money::toApiString($loan->outstanding_principal),
                    $principal,
                );
                $loan->updated_by = $actor->id;
                $loan->save();
            }

            $this->auditLogger->log('loan_payment.posted', $actor, $companyId, $payment);

            return $payment->fresh() ?? $payment;
        });
    }

    /**
     * @return array{loan: VehicleLoan, outstanding_principal: string, payments: list<array<string, mixed>>}
     */
    public function statement(int $companyId, int $loanId): array
    {
        $loan = VehicleLoan::query()->where('company_id', $companyId)->whereKey($loanId)->firstOrFail();
        $payments = LoanPayment::query()
            ->where('vehicle_loan_id', $loan->id)
            ->orderBy('payment_date')
            ->orderBy('id')
            ->get()
            ->map(fn (LoanPayment $p) => [
                'id' => $p->id,
                'payment_date' => $p->payment_date?->toDateString(),
                'amount' => Money::toApiString($p->amount),
                'principal_amount' => $p->principal_amount !== null ? Money::toApiString($p->principal_amount) : null,
                'interest_amount' => $p->interest_amount !== null ? Money::toApiString($p->interest_amount) : null,
                'breakdown_status' => $p->breakdown_status->value,
                'status' => $p->status,
                'journal_entry_id' => $p->journal_entry_id,
            ])->all();

        return [
            'loan' => $loan,
            'outstanding_principal' => Money::toApiString($loan->outstanding_principal),
            'payments' => $payments,
        ];
    }
}
