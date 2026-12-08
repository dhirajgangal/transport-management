<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\DriverSalaryHistory;
use App\Domain\Accounting\Models\DriverSalaryRecord;
use App\Domain\Accounting\Models\FastagAccount;
use App\Domain\Accounting\Models\FastagTransaction;
use App\Domain\Accounting\Models\VehicleLoan;
use App\Domain\Accounting\Services\AccountingAccess;
use App\Domain\Accounting\Services\DriverAdvanceAccountingService;
use App\Domain\Accounting\Services\DriverCompensationPostingService;
use App\Domain\Accounting\Services\DriverSalaryAccountingService;
use App\Domain\Accounting\Services\FastagAccountService;
use App\Domain\Accounting\Services\FinancialReadinessService;
use App\Domain\Accounting\Services\PostingIntent;
use App\Domain\Accounting\Services\VehicleFixedExpenseService;
use App\Domain\Accounting\Services\VehicleLoanService;
use App\Domain\Fleet\Enums\DriverCompensationType;
use App\Domain\Fleet\Models\DriverCompensationEntry;
use App\Domain\Shared\Services\IdempotencyService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Models\TripAdvance;
use App\Http\Controllers\Concerns\RetriesContention;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class Phase4EController extends Controller
{
    use RetriesContention;

    public function __construct(
        private readonly AccountingAccess $access,
        private readonly TenantContext $tenant,
        private readonly VehicleLoanService $loans,
        private readonly FastagAccountService $fastag,
        private readonly DriverSalaryAccountingService $salary,
        private readonly DriverCompensationPostingService $compensation,
        private readonly DriverAdvanceAccountingService $advances,
        private readonly VehicleFixedExpenseService $fixedExpenses,
        private readonly FinancialReadinessService $readiness,
        private readonly PostingIntent $intents,
        private readonly IdempotencyService $idempotency,
    ) {}

    public function indexLoans(Request $request): JsonResponse
    {
        if ($deny = $this->deny($request, 'loans')) {
            return $deny;
        }
        $rows = VehicleLoan::query()->orderByDesc('id')->limit(200)->get()->map(fn (VehicleLoan $l) => $this->loan($l));

        return ApiResponse::success(['vehicle_loans' => $rows]);
    }

    public function storeLoan(Request $request): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'loans')) {
            return $deny;
        }
        $data = $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'lender_name' => ['required', 'string', 'max:160'],
            'loan_reference' => ['nullable', 'string', 'max:120'],
            'start_date' => ['required', 'date'],
            'maturity_date' => ['nullable', 'date'],
            'original_principal' => ['required', 'string'],
            'opening_outstanding_principal' => ['nullable', 'string'],
            'interest_rate_percent' => ['nullable', 'string'],
            'emi_amount' => ['nullable', 'string'],
            'installment_frequency' => ['nullable', 'string'],
            'total_installments' => ['nullable', 'integer'],
            'terms_complete' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        try {
            return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), fn (): JsonResponse => ApiResponse::success(
                ['vehicle_loan' => $this->loan($this->loans->createLoan([...$data, 'company_id' => (int) $this->tenant->companyId()], $request->user()))],
                status: 201,
            )));
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }
    }

    public function showLoan(Request $request, int $vehicleLoan): JsonResponse
    {
        if ($deny = $this->deny($request, 'loans')) {
            return $deny;
        }
        $stmt = $this->loans->statement((int) $this->tenant->companyId(), $vehicleLoan);

        return ApiResponse::success([
            'vehicle_loan' => $this->loan($stmt['loan']),
            'outstanding_principal' => $stmt['outstanding_principal'],
            'payments' => $stmt['payments'],
        ]);
    }

    public function disburseLoan(Request $request, int $vehicleLoan): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'loans')) {
            return $deny;
        }
        $data = $request->validate([
            'amount' => ['required', 'string'],
            'payment_date' => ['required', 'date'],
            'payment_account_id' => ['required', 'integer'],
            'client_uuid' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        // A retry with the same Idempotency-Key replays the first answer instead of posting again.
        return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $vehicleLoan): JsonResponse {
            try {
                $payment = $this->loans->postDisbursement((int) $this->tenant->companyId(), $vehicleLoan, $data, $request->user());
            } catch (AccountingException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
            }

            return ApiResponse::success(['loan_payment' => $this->loanPayment($payment)], status: 201);
        }));
    }

    public function payLoanEmi(Request $request, int $vehicleLoan): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'loans')) {
            return $deny;
        }
        $data = $request->validate([
            'amount' => ['required', 'string'],
            'payment_date' => ['required', 'date'],
            'payment_account_id' => ['nullable', 'integer'],
            'principal_amount' => ['nullable', 'string'],
            'interest_amount' => ['nullable', 'string'],
            'fee_amount' => ['nullable', 'string'],
            'loan_installment_id' => ['nullable', 'integer'],
            'funding_source' => ['nullable', 'in:company,partner'],
            'partner_id' => ['nullable', 'integer'],
            'partner_funding_classification' => ['nullable', 'string'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'client_uuid' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        // A retry with the same Idempotency-Key replays the first answer instead of posting again.
        return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $vehicleLoan): JsonResponse {
            try {
                $payment = $this->loans->postEmiPayment((int) $this->tenant->companyId(), $vehicleLoan, $data, $request->user());
            } catch (AccountingException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
            }

            return ApiResponse::success(['loan_payment' => $this->loanPayment($payment)], status: 201);
        }));
    }

    public function classifyLoanPayment(Request $request, int $loanPayment): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'loans')) {
            return $deny;
        }
        $data = $request->validate([
            'principal_amount' => ['required', 'string'],
            'interest_amount' => ['required', 'string'],
            'fee_amount' => ['nullable', 'string'],
            'payment_account_id' => ['nullable', 'integer'],
        ]);

        return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $loanPayment): JsonResponse {
            try {
                $payment = $this->loans->classifyPendingPayment((int) $this->tenant->companyId(), $loanPayment, $data, $request->user());
            } catch (AccountingException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
            }

            return ApiResponse::success(['loan_payment' => $this->loanPayment($payment)]);
        }));
    }

    public function indexFastag(Request $request): JsonResponse
    {
        if ($deny = $this->deny($request, 'fastag')) {
            return $deny;
        }
        $rows = FastagAccount::query()->orderByDesc('id')->limit(200)->get()
            ->map(fn (FastagAccount $a) => $this->fastagAccount($a));

        return ApiResponse::success(['fastag_accounts' => $rows]);
    }

    public function updateFastag(Request $request, int $fastagAccount): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'fastag')) {
            return $deny;
        }
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'provider_name' => ['sometimes', 'required', 'string', 'max:120'],
            'masked_tag_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'status' => ['sometimes', 'in:active,closed'],
        ]);

        return ApiResponse::success(['fastag_account' => $this->fastagAccount(
            $this->fastag->updateAccount((int) $this->tenant->companyId(), $fastagAccount, $data, $request->user()),
        )]);
    }

    public function storeFastag(Request $request): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'fastag')) {
            return $deny;
        }
        $data = $request->validate([
            'vehicle_id' => ['nullable', 'integer'],
            'provider_name' => ['nullable', 'string', 'max:120'],
            'provider_code' => ['nullable', 'string', 'max:64'],
            'custom_provider_name' => ['nullable', 'string', 'max:160'],
            'fastag_provider_id' => ['nullable', 'integer'],
            'fastag_connection_id' => ['nullable', 'integer'],
            'wallet_scope' => ['nullable', 'in:individual,shared'],
            'masked_tag_id' => ['nullable', 'string', 'max:64'],
            'provider_account_ref' => ['nullable', 'string', 'max:191'],
            'name' => ['required', 'string', 'max:160'],
            'opening_balance' => ['nullable', 'string'],
            'opening_balance_known' => ['nullable', 'boolean'],
            'opening_balance_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        if (empty($data['provider_name']) && empty($data['provider_code']) && empty($data['custom_provider_name'])) {
            $data['provider_name'] = 'Manual';
        }
        try {
            return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), fn (): JsonResponse => ApiResponse::success(
                ['fastag_account' => $this->fastagAccount($this->fastag->createAccount([...$data, 'company_id' => (int) $this->tenant->companyId()], $request->user()))],
                status: 201,
            )));
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }
    }

    public function fastagStatement(Request $request, int $fastagAccount): JsonResponse
    {
        if ($deny = $this->deny($request, 'fastag')) {
            return $deny;
        }
        $stmt = $this->fastag->statement((int) $this->tenant->companyId(), $fastagAccount);

        return ApiResponse::success([
            'fastag_account' => $this->fastagAccount($stmt['account']),
            'balance' => $stmt['balance'],
            'calculated_balance' => $stmt['calculated_balance'],
            'opening_balance_known' => $stmt['opening_balance_known'],
            'opening_balance' => $stmt['opening_balance'],
            'provider_verified_balance' => $stmt['provider_verified_balance'],
            'provider_verified_balance_at' => $stmt['provider_verified_balance_at'],
            'notes' => $stmt['notes'],
            'transactions' => $stmt['transactions'],
        ]);
    }

    public function fastagRecharge(Request $request, int $fastagAccount): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'fastag')) {
            return $deny;
        }
        $data = $request->validate([
            'amount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?\z/'],
            'transaction_date' => ['required', 'date'],
            'accounting_date' => ['nullable', 'date'],
            'payment_account_id' => ['required', 'integer'],
            'vehicle_id' => ['nullable', 'integer'],
            'client_uuid' => ['required', 'uuid'],
            'external_transaction_id' => ['nullable', 'string', 'max:191'],
            'payment_reference' => ['nullable', 'string', 'max:191'],
            'evidence_path' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        try {
            $txn = $this->retryContention(fn () => $this->fastag->postRecharge((int) $this->tenant->companyId(), $fastagAccount, $data, $request->user()));
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['fastag_transaction' => $this->fastagTxn($txn)], status: 201);
    }

    public function showRecharge(Request $request, int $fastagAccount, string $clientUuid): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'fastag')) {
            return $deny;
        }
        $companyId = (int) $this->tenant->companyId();
        $txn = $this->recharge($companyId, $fastagAccount, $clientUuid);
        if ($txn !== null) {
            return ApiResponse::success(['fastag_transaction' => $this->fastagTxn($txn)]);
        }
        if ($this->intents->isCancelled($companyId, 'fastag_transaction', $clientUuid, 'recharge')) {
            $cancelled = PostingIntent::cancelled();

            return ApiResponse::error($cancelled->errorCode, $cancelled->getMessage(), $cancelled->status);
        }

        return ApiResponse::error('posting_not_found', 'Nothing has been posted with this client_uuid.', 404);
    }

    public function cancelRecharge(Request $request, int $fastagAccount, string $clientUuid): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'fastag')) {
            return $deny;
        }
        $companyId = (int) $this->tenant->companyId();
        FastagAccount::query()->where('company_id', $companyId)->whereKey($fastagAccount)->firstOrFail();
        if ($this->retryContention(fn () => $this->intents->cancel($companyId, 'fastag_transaction', $clientUuid, $request->user(), 'recharge'))) {
            return ApiResponse::success(['state' => 'cancelled', 'client_uuid' => $clientUuid]);
        }
        $txn = $this->recharge($companyId, $fastagAccount, $clientUuid);
        abort_if($txn === null, 404);

        return ApiResponse::success(['state' => 'posted', 'fastag_transaction' => $this->fastagTxn($txn)]);
    }

    private function recharge(int $companyId, int $fastagAccount, string $clientUuid): ?FastagTransaction
    {
        return FastagTransaction::query()
            ->where('company_id', $companyId)
            ->where('fastag_account_id', $fastagAccount)
            ->where('client_uuid', $clientUuid)
            ->first();
    }

    public function fastagToll(Request $request, int $fastagAccount): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'fastag')) {
            return $deny;
        }
        $data = $request->validate([
            'amount' => ['required', 'string'],
            'transaction_date' => ['required', 'date'],
            'accounting_date' => ['nullable', 'date'],
            'trip_id' => ['nullable', 'integer'],
            'trip_expense_id' => ['nullable', 'integer'],
            'vehicle_id' => ['nullable', 'integer'],
            'plaza_id' => ['nullable', 'string', 'max:64'],
            'plaza_name' => ['nullable', 'string', 'max:160'],
            'client_uuid' => ['nullable', 'uuid'],
            'external_transaction_id' => ['nullable', 'string', 'max:191'],
            'payment_reference' => ['nullable', 'string', 'max:191'],
            'evidence_path' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        // A retried request under the same key records the money once.
        return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $fastagAccount): JsonResponse {
            try {
                $txn = $this->fastag->postToll((int) $this->tenant->companyId(), $fastagAccount, $data, $request->user());
            } catch (AccountingException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
            }

            return ApiResponse::success(['fastag_transaction' => $this->fastagTxn($txn)], status: 201);
        }));
    }

    public function fastagAggregateToll(Request $request, int $fastagAccount): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'fastag')) {
            return $deny;
        }
        $data = $request->validate([
            'granularity' => ['required', 'in:trip_aggregate,daily_aggregate'],
            'funding_source' => ['nullable', 'in:wallet,payment_account,liability'],
            'amount' => ['required', 'string'],
            'transaction_date' => ['required', 'date'],
            'accounting_date' => ['nullable', 'date'],
            'trip_id' => ['nullable', 'integer'],
            'vehicle_id' => ['nullable', 'integer'],
            'payment_account_id' => ['nullable', 'integer'],
            'trip_expense_id' => ['nullable', 'integer'],
            'client_uuid' => ['nullable', 'uuid'],
            'external_transaction_id' => ['nullable', 'string', 'max:191'],
            'payment_reference' => ['nullable', 'string', 'max:191'],
            'evidence_path' => ['nullable', 'string', 'max:255'],
            'plaza_id' => ['nullable', 'string', 'max:64'],
            'plaza_name' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        // A retried request under the same key records the money once.
        return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $fastagAccount): JsonResponse {
            try {
                $txn = $this->fastag->postAggregateToll(
                    (int) $this->tenant->companyId(),
                    $fastagAccount,
                    $data,
                    $request->user(),
                );
            } catch (AccountingException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
            }

            return ApiResponse::success(['fastag_transaction' => $this->fastagTxn($txn)], status: 201);
        }));
    }

    public function fastagRefund(Request $request, int $fastagAccount): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'fastag')) {
            return $deny;
        }
        $data = $request->validate([
            'amount' => ['required', 'string'],
            'transaction_date' => ['required', 'date'],
            'accounting_date' => ['nullable', 'date'],
            'refund_of' => ['nullable', 'in:toll,recharge'],
            'payment_account_id' => ['nullable', 'integer'],
            'trip_id' => ['nullable', 'integer'],
            'vehicle_id' => ['nullable', 'integer'],
            'client_uuid' => ['nullable', 'uuid'],
            'external_transaction_id' => ['nullable', 'string', 'max:191'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        // A retried request under the same key records the money once.
        return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $fastagAccount): JsonResponse {
            try {
                $txn = $this->fastag->postRefund((int) $this->tenant->companyId(), $fastagAccount, $data, $request->user());
            } catch (AccountingException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
            }

            return ApiResponse::success(['fastag_transaction' => $this->fastagTxn($txn)], status: 201);
        }));
    }

    public function salaryHistory(Request $request, int $driver): JsonResponse
    {
        if ($deny = $this->deny($request, 'driver_salary')) {
            return $deny;
        }
        $rows = DriverSalaryHistory::query()->where('driver_id', $driver)->orderByDesc('effective_from')->get()
            ->map(fn (DriverSalaryHistory $h) => [
                'id' => $h->id,
                'compensation_type' => $h->compensation_type->value,
                'monthly_salary_amount' => $h->monthly_salary_amount !== null ? Money::toApiString($h->monthly_salary_amount) : null,
                'effective_from' => $h->effective_from?->toDateString(),
                'effective_to' => $h->effective_to?->toDateString(),
            ]);

        return ApiResponse::success(['salary_history' => $rows]);
    }

    public function storeSalaryHistory(Request $request, int $driver): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'driver_salary')) {
            return $deny;
        }
        $data = $request->validate([
            'compensation_type' => ['required', Rule::enum(DriverCompensationType::class)],
            'monthly_salary_amount' => ['nullable', 'string'],
            'daily_allowance_amount' => ['nullable', 'string'],
            'daily_wage_amount' => ['nullable', 'string'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        try {
            $row = $this->salary->addSalaryHistory((int) $this->tenant->companyId(), $driver, $data, $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['salary_history' => ['id' => $row->id]], status: 201);
    }

    public function storeSalaryAdvance(Request $request, int $driver): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'driver_salary')) {
            return $deny;
        }
        $data = $request->validate([
            'amount' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'advance_date' => ['required', 'date_format:Y-m-d'],
            'payment_account_id' => ['required', 'integer'],
            'client_uuid' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        return DB::transaction(fn () => $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $driver): JsonResponse {
            try {
                $advance = $this->salary->recordAdvance((int) $this->tenant->companyId(), $driver, $data, $request->user());
            } catch (AccountingException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
            }

            return ApiResponse::success(['driver_salary_advance' => [
                'id' => $advance->id,
                'amount' => Money::toApiString($advance->amount),
                'journal_entry_id' => $advance->journal_entry_id,
            ]], status: 201);
        }));
    }

    public function allocateSalaryAdvance(Request $request, int $driverSalaryAdvance): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'driver_salary')) {
            return $deny;
        }
        $data = $request->validate([
            'salary_record_id' => ['required', 'integer'],
            'amount' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'allocation_date' => ['required', 'date_format:Y-m-d'],
            'client_uuid' => ['nullable', 'uuid'],
        ]);

        return DB::transaction(fn () => $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $driverSalaryAdvance): JsonResponse {
            try {
                $allocation = $this->salary->allocateAdvance((int) $this->tenant->companyId(), $driverSalaryAdvance, $data, $request->user());
            } catch (AccountingException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
            }

            return ApiResponse::success([
                'allocation' => ['id' => $allocation->id, 'amount' => Money::toApiString($allocation->amount)],
                'driver_salary_record' => $this->salaryRecord(DriverSalaryRecord::query()->findOrFail($allocation->driver_salary_record_id)),
            ], status: 201);
        }));
    }

    public function accrueSalary(Request $request): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'driver_salary')) {
            return $deny;
        }
        $data = $request->validate([
            'driver_id' => ['required', 'integer'],
            'period_label' => ['required', 'string', 'max:32'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date'],
            'gross_amount' => ['required', 'string'],
            'adjustment_amount' => ['nullable', 'string'],
            'salary_history_id' => ['nullable', 'integer'],
            'client_uuid' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        try {
            $record = $this->salary->accrueSalary([...$data, 'company_id' => (int) $this->tenant->companyId()], $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['driver_salary_record' => $this->salaryRecord($record)], status: 201);
    }

    public function paySalary(Request $request, int $driverSalaryRecord): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'driver_salary')) {
            return $deny;
        }
        $data = $request->validate([
            'amount' => ['required', 'string'],
            'payment_date' => ['required', 'date'],
            'payment_account_id' => ['required', 'integer'],
            'client_uuid' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        // A retry with the same Idempotency-Key replays the first answer instead of paying again.
        return DB::transaction(fn () => $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $driverSalaryRecord) {
            try {
                $payment = $this->salary->paySalary((int) $this->tenant->companyId(), $driverSalaryRecord, $data, $request->user());
                $record = DriverSalaryRecord::query()->findOrFail($driverSalaryRecord);
            } catch (AccountingException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
            }

            return ApiResponse::success([
                'driver_salary_payment' => [
                    'id' => $payment->id,
                    'amount' => Money::toApiString($payment->amount),
                    'journal_entry_id' => $payment->journal_entry_id,
                ],
                'driver_salary_record' => $this->salaryRecord($record->fresh() ?? $record),
            ], status: 201);
        }));
    }

    public function accrueCompensation(Request $request, int $compensationEntry): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'driver_compensation')) {
            return $deny;
        }
        try {
            $entry = $this->compensation->accrue((int) $this->tenant->companyId(), $compensationEntry, $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['driver_compensation_entry' => $this->compEntry($entry)]);
    }

    public function payCompensation(Request $request, int $compensationEntry): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'driver_compensation')) {
            return $deny;
        }
        $data = $request->validate([
            'payment_account_id' => ['required', 'integer'],
            'payment_date' => ['required', 'date'],
            'amount' => ['nullable', 'string'],
            'client_uuid' => ['nullable', 'uuid'],
        ]);

        // A retry with the same Idempotency-Key replays the first answer instead of paying again.
        return DB::transaction(fn () => $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $compensationEntry) {
            try {
                $entry = $this->compensation->pay((int) $this->tenant->companyId(), $compensationEntry, $data, $request->user());
            } catch (AccountingException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
            }

            return ApiResponse::success(['driver_compensation_entry' => $this->compEntry($entry)]);
        }));
    }

    public function reverseSettlement(Request $request, int $driverAdvanceSettlement): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'driver_settlements')) {
            return $deny;
        }
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'reversal_date' => ['nullable', 'date'],
        ]);

        return $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $driverAdvanceSettlement): JsonResponse {
            try {
                $row = $this->advances->reverseSettlement((int) $this->tenant->companyId(), $driverAdvanceSettlement, $data['reason'], $data['reversal_date'] ?? null, $request->user());
            } catch (AccountingException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
            }

            return ApiResponse::success(['driver_advance_settlement' => ['id' => $row->id, 'posting_status' => $row->posting_status]]);
        });
    }

    public function postAdvance(Request $request, int $tripAdvance): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'driver_advances')) {
            return $deny;
        }
        $data = $request->validate(['payment_account_id' => ['required', 'integer']]);

        return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $tripAdvance): JsonResponse {
            try {
                $adv = $this->advances->postIssuance((int) $this->tenant->companyId(), $tripAdvance, $data, $request->user());
            } catch (AccountingException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
            }

            return ApiResponse::success(['trip_advance' => [
                'id' => $adv->id,
                'amount' => Money::toApiString($adv->amount),
                'posting_status' => $adv->posting_status,
                'journal_entry_id' => $adv->journal_entry_id,
            ]]);
        }));
    }

    /** The user gives up on an unconfirmed money entry sent under an Idempotency-Key. */
    public function cancelSubmission(Request $request, string $key): JsonResponse
    {
        return $this->retryContention(fn () => ApiResponse::success($this->idempotency->cancel($request->user(), $key)));
    }

    public function postAdvanceSettlement(Request $request, int $trip): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'driver_settlements')) {
            return $deny;
        }
        $data = $request->validate([
            'settlement_date' => ['nullable', 'date'],
            'payment_account_id' => ['nullable', 'integer'],
            'record_return' => ['nullable', 'boolean'],
            'return_amount' => ['nullable', 'string'],
        ]);

        // A retried request under the same key records the money once.
        return $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $trip): JsonResponse {
            try {
                $settlement = $this->advances->postSettlement((int) $this->tenant->companyId(), $trip, $data, $request->user());
            } catch (AccountingException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
            }

            return ApiResponse::success(['driver_advance_settlement' => [
                'id' => $settlement->id,
                'utilized_amount' => Money::toApiString($settlement->utilized_amount),
                'returned_amount' => Money::toApiString($settlement->returned_amount),
                'reimbursement_payable_amount' => Money::toApiString($settlement->reimbursement_payable_amount),
                'outstanding_amount' => Money::toApiString($settlement->outstanding_amount),
                'posting_status' => $settlement->posting_status,
                'utilization_journal_entry_id' => $settlement->utilization_journal_entry_id,
                'return_journal_entry_id' => $settlement->return_journal_entry_id,
                'reimbursement_accrual_journal_entry_id' => $settlement->reimbursement_accrual_journal_entry_id,
            ]]);
        });
    }

    public function payReimbursement(Request $request, int $driverAdvanceSettlement): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'driver_settlements')) {
            return $deny;
        }
        $data = $request->validate([
            'amount' => ['required', 'string'],
            'payment_date' => ['required', 'date'],
            'payment_account_id' => ['required', 'integer'],
            'client_uuid' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        // A retried request under the same key records the money once.
        return $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $driverAdvanceSettlement): JsonResponse {
            try {
                $event = $this->advances->payReimbursement(
                    (int) $this->tenant->companyId(),
                    $driverAdvanceSettlement,
                    $data,
                    $request->user(),
                );
            } catch (AccountingException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
            }

            return ApiResponse::success(['reimbursement_event' => [
                'id' => $event->id,
                'amount' => Money::toApiString($event->amount),
            ]], status: 201);
        });
    }

    public function storeFixedExpense(Request $request): JsonResponse
    {
        if ($deny = $this->denyManage($request, 'loans')) {
            return $deny;
        }
        $data = $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'expense_code' => ['required', 'string'],
            'expense_date' => ['required', 'date'],
            'amount' => ['required', 'string'],
            'payment_account_id' => ['required', 'integer'],
            'classification' => ['nullable', 'string'],
            'expense_category_id' => ['nullable', 'integer'],
            'client_uuid' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        try {
            $row = $this->fixedExpenses->post([...$data, 'company_id' => (int) $this->tenant->companyId()], $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['vehicle_fixed_expense' => [
            'id' => $row->id,
            'amount' => Money::toApiString($row->amount),
            'expense_code' => $row->expense_code,
            'journal_entry_id' => $row->journal_entry_id,
        ]], status: 201);
    }

    public function financialReadiness(Request $request): JsonResponse
    {
        if ($deny = $this->deny($request, 'reports')) {
            return $deny;
        }

        return ApiResponse::success([
            'financial_readiness' => $this->readiness->forCompany((int) $this->tenant->companyId()),
        ]);
    }

    public function driverLedger(Request $request, int $driver): JsonResponse
    {
        if (! $this->access->canReadDriverFinancials($request->user(), $driver)) {
            return ApiResponse::error('forbidden', 'Driver financial ledger access denied.', 403);
        }

        $advances = TripAdvance::query()->where('driver_id', $driver)->orderBy('advance_date')->get()
            ->map(fn (TripAdvance $a) => [
                'id' => $a->id,
                'amount' => Money::toApiString($a->amount),
                'posting_status' => $a->posting_status ?? 'unposted',
                'journal_entry_id' => $a->journal_entry_id,
            ]);
        $comps = DriverCompensationEntry::query()->where('driver_id', $driver)->orderBy('entry_date')->get()
            ->map(fn (DriverCompensationEntry $e) => $this->compEntry($e));
        $salaries = DriverSalaryRecord::query()->where('driver_id', $driver)->orderBy('period_start')->get()
            ->map(fn (DriverSalaryRecord $r) => $this->salaryRecord($r));

        return ApiResponse::success([
            'driver_financial_ledger' => [
                'driver_id' => $driver,
                'advances' => $advances,
                'compensation_entries' => $comps,
                'salary_records' => $salaries,
            ],
        ]);
    }

    private function deny(Request $request, string $area): ?JsonResponse
    {
        if (! $this->access->canReadPhase4E($request->user(), $area)) {
            return ApiResponse::error('forbidden', 'Permission required.', 403);
        }

        return null;
    }

    private function denyManage(Request $request, string $area): ?JsonResponse
    {
        if (! $this->access->canManagePhase4E($request->user(), $area)) {
            return ApiResponse::error('forbidden', 'Manage permission required.', 403);
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function loan(VehicleLoan $loan): array
    {
        return [
            'id' => $loan->id,
            'vehicle_id' => $loan->vehicle_id,
            'lender_name' => $loan->lender_name,
            'original_principal' => Money::toApiString($loan->original_principal),
            'outstanding_principal' => Money::toApiString($loan->outstanding_principal),
            'emi_amount' => $loan->emi_amount !== null ? Money::toApiString($loan->emi_amount) : null,
            'status' => $loan->status,
        ];
    }

    /** @return array<string, mixed> */
    private function loanPayment($payment): array
    {
        return [
            'id' => $payment->id,
            'amount' => Money::toApiString($payment->amount),
            'principal_amount' => $payment->principal_amount !== null ? Money::toApiString($payment->principal_amount) : null,
            'interest_amount' => $payment->interest_amount !== null ? Money::toApiString($payment->interest_amount) : null,
            'breakdown_status' => $payment->breakdown_status->value ?? $payment->breakdown_status,
            'status' => $payment->status,
            'journal_entry_id' => $payment->journal_entry_id,
        ];
    }

    /** @return array<string, mixed> */
    private function fastagAccount(FastagAccount $a): array
    {
        return [
            'id' => $a->id,
            'vehicle_id' => $a->vehicle_id,
            'fastag_connection_id' => $a->fastag_connection_id,
            'fastag_provider_id' => $a->fastag_provider_id,
            'provider_name' => $a->provider_name,
            'custom_provider_name' => $a->custom_provider_name,
            'wallet_scope' => $a->wallet_scope,
            'name' => $a->name,
            'opening_balance_known' => (bool) $a->opening_balance_known,
            'opening_balance' => $a->opening_balance_known
                ? Money::toApiString((string) $a->opening_balance)
                : null,
            'provider_verified_balance' => $a->provider_verified_balance !== null
                ? Money::toApiString((string) $a->provider_verified_balance)
                : null,
            'status' => $a->status,
        ];
    }

    /** @return array<string, mixed> */
    private function fastagTxn(FastagTransaction $txn): array
    {
        return [
            'id' => $txn->id,
            'company_id' => $txn->company_id,
            'client_uuid' => $txn->client_uuid,
            'fastag_account_id' => $txn->fastag_account_id,
            'payment_account_id' => $txn->payment_account_id,
            'transaction_date' => $txn->transaction_date?->toDateString(),
            'type' => $txn->transaction_type->value,
            'source' => $txn->source,
            'granularity' => $txn->granularity,
            'funding_source' => $txn->funding_source,
            'amount' => Money::toApiString($txn->amount),
            'vehicle_id' => $txn->vehicle_id,
            'trip_id' => $txn->trip_id,
            'journal_entry_id' => $txn->journal_entry_id,
            'external_transaction_id' => $txn->external_transaction_id,
        ];
    }

    /** @return array<string, mixed> */
    private function salaryRecord(DriverSalaryRecord $r): array
    {
        return [
            'id' => $r->id,
            'driver_id' => $r->driver_id,
            'period_label' => $r->period_label,
            'gross_amount' => Money::toApiString($r->gross_amount),
            'payable_amount' => Money::toApiString($r->payable_amount),
            'paid_amount' => Money::toApiString($r->paid_amount),
            'advance_allocated_amount' => Money::toApiString($r->advance_allocated_amount ?? '0'),
            'outstanding_amount' => Money::toApiString($r->outstanding_amount),
            'status' => $r->status,
            'accrual_journal_entry_id' => $r->accrual_journal_entry_id,
        ];
    }

    /** @return array<string, mixed> */
    private function compEntry(DriverCompensationEntry $e): array
    {
        return [
            'id' => $e->id,
            'days' => $e->days,
            'rate_snapshot' => Money::toApiString($e->rate_snapshot),
            'amount' => Money::toApiString($e->amount),
            'paid_amount' => Money::toApiString($e->paid_amount ?? '0'),
            'posting_status' => $e->posting_status ?? 'unposted',
            'journal_entry_id' => $e->journal_entry_id,
            'compensation_type' => $e->compensation_type_snapshot instanceof \BackedEnum
                ? $e->compensation_type_snapshot->value
                : (string) $e->compensation_type_snapshot,
        ];
    }
}
