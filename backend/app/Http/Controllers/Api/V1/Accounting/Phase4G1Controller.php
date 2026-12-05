<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\CashCreditFacility;
use App\Domain\Accounting\Models\VehicleFixedExpense;
use App\Domain\Accounting\Services\CashCreditFacilityService;
use App\Domain\Accounting\Services\OnlineTollPaymentService;
use App\Domain\Accounting\Services\VehicleFixedExpenseService;
use App\Domain\Shared\Services\IdempotencyService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Concerns\RetriesContention;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class Phase4G1Controller extends Controller
{
    use RetriesContention;

    public function __construct(
        private readonly CashCreditFacilityService $cashCredit,
        private readonly OnlineTollPaymentService $onlineToll,
        private readonly VehicleFixedExpenseService $fixedExpenses,
        private readonly TenantContext $tenant,
        private readonly OperationalAccess $ops,
        private readonly IdempotencyService $idempotency,
    ) {}

    public function indexCashCredit(Request $request): JsonResponse
    {
        if ($deny = $this->deny($request, 'cash_credit.read', 'cash_credit.manage')) {
            return $deny;
        }

        $rows = CashCreditFacility::query()->orderByDesc('id')->limit(200)->get()
            ->map(fn (CashCreditFacility $f) => $this->facilityPayload($f));

        return ApiResponse::success(['cash_credit_facilities' => $rows]);
    }

    public function storeCashCredit(Request $request): JsonResponse
    {
        if ($deny = $this->deny($request, 'cash_credit.manage')) {
            return $deny;
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'lender_name' => ['required', 'string', 'max:160'],
            'facility_reference' => ['nullable', 'string', 'max:120'],
            'vehicle_id' => ['nullable', 'integer'],
            'vehicle_group_id' => ['nullable', 'integer'],
            'credit_limit' => ['required', 'string'],
            'opening_utilized_balance' => ['nullable', 'string'],
            'opening_balance_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        try {
            return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), fn (): JsonResponse => ApiResponse::success(
                ['cash_credit_facility' => $this->facilityPayload($this->cashCredit->create([
                    ...$data,
                    'company_id' => (int) $this->tenant->companyId(),
                ], $request->user()))],
                status: 201,
            )));
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }
    }

    public function showCashCredit(Request $request, int $cashCreditFacility): JsonResponse
    {
        if ($deny = $this->deny($request, 'cash_credit.read', 'cash_credit.manage')) {
            return $deny;
        }
        $stmt = $this->cashCredit->statement((int) $this->tenant->companyId(), $cashCreditFacility);

        return ApiResponse::success([
            'cash_credit_facility' => $this->facilityPayload($stmt['facility'], $stmt['available_credit']),
            'transactions' => $stmt['transactions'],
        ]);
    }

    public function drawdown(Request $request, int $cashCreditFacility): JsonResponse
    {
        return $this->ccTxn($request, $cashCreditFacility, 'drawdown');
    }

    public function repayPrincipal(Request $request, int $cashCreditFacility): JsonResponse
    {
        return $this->ccTxn($request, $cashCreditFacility, 'principal_repayment');
    }

    public function postInterest(Request $request, int $cashCreditFacility): JsonResponse
    {
        if ($deny = $this->deny($request, 'cash_credit.manage')) {
            return $deny;
        }
        $data = $request->validate([
            'amount' => ['required', 'string'],
            'transaction_date' => ['required', 'date'],
            'settlement_mode' => ['nullable', 'in:pay_cash,charge_to_facility'],
            'payment_account_id' => ['nullable', 'integer'],
            'client_uuid' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        if (($data['settlement_mode'] ?? 'pay_cash') === 'pay_cash' && empty($data['payment_account_id'])) {
            return ApiResponse::error('payment_account_required', 'payment_account_id required for pay_cash interest.', 422);
        }

        // A retry with the same Idempotency-Key replays the first answer instead of posting again.
        return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $cashCreditFacility): JsonResponse {
            try {
                $txn = $this->cashCredit->postInterest(
                    (int) $this->tenant->companyId(),
                    $cashCreditFacility,
                    $data,
                    $request->user(),
                );
            } catch (AccountingException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
            }

            return ApiResponse::success(['cash_credit_transaction' => [
                'id' => $txn->id,
                'type' => $txn->transaction_type->value,
                'amount' => Money::toApiString($txn->amount),
                'journal_entry_id' => $txn->journal_entry_id,
            ]], status: 201);
        }));
    }

    public function storeOnlineToll(Request $request): JsonResponse
    {
        if ($deny = $this->deny($request, 'online_toll.manage', 'fastag.manage', 'accounting.manage')) {
            return $deny;
        }
        $data = $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'payment_mode' => ['required', 'in:direct_online,liability_settlement'],
            'payment_date' => ['required', 'date'],
            'amount' => ['required', 'string'],
            'payment_account_id' => ['required', 'integer'],
            'trip_id' => ['nullable', 'integer'],
            'trip_expense_id' => ['nullable', 'integer'],
            'fastag_account_id' => ['nullable', 'integer'],
            'external_reference' => ['nullable', 'string', 'max:120'],
            'client_uuid' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        try {
            $row = $this->onlineToll->post([
                ...$data,
                'company_id' => (int) $this->tenant->companyId(),
            ], $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['online_toll_payment' => [
            'id' => $row->id,
            'payment_mode' => $row->payment_mode->value,
            'amount' => Money::toApiString($row->amount),
            'journal_entry_id' => $row->journal_entry_id,
        ]], status: 201);
    }

    public function indexFixedExpenses(Request $request): JsonResponse
    {
        if ($deny = $this->deny($request, 'expenses.post')) {
            return $deny;
        }
        $data = $request->validate([
            'status' => ['sometimes', 'string', 'in:draft,posted'],
            'vehicle_id' => ['sometimes', 'integer'],
            'search' => ['sometimes', 'nullable', 'string', 'max:64'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $query = VehicleFixedExpense::query()
            ->where('company_id', (int) $this->tenant->companyId())
            ->where('status', $data['status'] ?? 'draft')
            ->orderByDesc('id');
        if (! empty($data['vehicle_id'])) {
            $query->where('vehicle_id', (int) $data['vehicle_id']);
        }
        if (! empty($data['search'])) {
            $query->where('expense_code', 'like', '%'.addcslashes($data['search'], '%_\\').'%');
        }
        $page = $query->paginate((int) ($data['per_page'] ?? 25));

        return ApiResponse::success([
            'vehicle_fixed_expenses' => collect($page->items())->map(fn (VehicleFixedExpense $row): array => $this->expensePayload($row))->all(),
            'posting' => 'not_performed',
        ], [
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ]);
    }

    public function enterFixedExpense(Request $request): JsonResponse
    {
        if ($deny = $this->deny($request, 'expenses.enter', 'expenses.manage', 'accounting.manage')) {
            return $deny;
        }
        $data = $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'expense_code' => ['required', 'string'],
            'expense_date' => ['required', 'date'],
            'payment_date' => ['nullable', 'date'],
            'amount' => ['required', 'string'],
            'payment_account_id' => ['nullable', 'integer'],
            'classification' => ['nullable', 'string'],
            'expense_category_id' => ['nullable', 'integer'],
            'client_uuid' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
            'entry_source' => ['nullable', 'string', 'max:32'],
        ]);
        try {
            $row = $this->fixedExpenses->enter([
                ...$data,
                'company_id' => (int) $this->tenant->companyId(),
            ], $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['vehicle_fixed_expense' => $this->expensePayload($row)], status: 201);
    }

    public function postFixedExpense(Request $request, int $vehicleFixedExpense): JsonResponse
    {
        if ($deny = $this->deny($request, 'expenses.post', 'accounting.manage')) {
            return $deny;
        }
        $data = $request->validate([
            'payment_account_id' => ['nullable', 'integer'],
            'payment_date' => ['nullable', 'date'],
        ]);
        try {
            $row = $this->fixedExpenses->approveAndPost(
                (int) $this->tenant->companyId(),
                $vehicleFixedExpense,
                $request->user(),
                $data,
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['vehicle_fixed_expense' => $this->expensePayload($row)]);
    }

    private function ccTxn(Request $request, int $facilityId, string $kind): JsonResponse
    {
        if ($deny = $this->deny($request, 'cash_credit.manage')) {
            return $deny;
        }
        $data = $request->validate([
            'amount' => ['required', 'string'],
            'transaction_date' => ['required', 'date'],
            'payment_account_id' => ['required', 'integer'],
            'client_uuid' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        // A retry with the same Idempotency-Key replays the first answer instead of posting again.
        return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $facilityId, $kind): JsonResponse {
            try {
                $txn = $kind === 'drawdown'
                    ? $this->cashCredit->drawdown((int) $this->tenant->companyId(), $facilityId, $data, $request->user())
                    : $this->cashCredit->repayPrincipal((int) $this->tenant->companyId(), $facilityId, $data, $request->user());
            } catch (AccountingException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
            }

            return ApiResponse::success(['cash_credit_transaction' => [
                'id' => $txn->id,
                'type' => $txn->transaction_type->value,
                'amount' => Money::toApiString($txn->amount),
                'journal_entry_id' => $txn->journal_entry_id,
            ]], status: 201);
        }));
    }

    /**
     * @return array<string, mixed>
     */
    private function facilityPayload(CashCreditFacility $f, ?string $available = null): array
    {
        $limit = Money::toApiString($f->credit_limit);
        $utilized = Money::toApiString($f->outstanding_utilized);

        return [
            'id' => $f->id,
            'uuid' => $f->uuid,
            'name' => $f->name,
            'lender_name' => $f->lender_name,
            'facility_reference' => $f->facility_reference,
            'vehicle_id' => $f->vehicle_id,
            'vehicle_group_id' => $f->vehicle_group_id,
            'credit_limit' => $limit,
            'opening_utilized_balance' => Money::toApiString($f->opening_utilized_balance),
            'outstanding_utilized' => $utilized,
            'available_credit' => $available ?? Money::subtract($limit, $utilized),
            'opening_posted' => (bool) $f->opening_posted,
            'status' => $f->status,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function expensePayload(VehicleFixedExpense $row): array
    {
        return [
            'id' => $row->id,
            'vehicle_id' => $row->vehicle_id,
            'expense_code' => $row->expense_code,
            'expense_date' => $this->dateString($row->getAttribute('expense_date')),
            'payment_date' => $this->dateString($row->getAttribute('payment_date')),
            'amount' => Money::toApiString($row->amount),
            'status' => $row->status,
            'entry_source' => $row->entry_source,
            'journal_entry_id' => $row->journal_entry_id,
            'approved_by' => $row->approved_by,
        ];
    }

    private function deny(Request $request, string ...$permissions): ?JsonResponse
    {
        if ($this->ops->isDriver($request->user())) {
            return ApiResponse::error('forbidden', 'Drivers cannot access this accounting endpoint.', 403);
        }
        foreach ($permissions as $permission) {
            if ($this->ops->can($request->user(), $permission) || $this->ops->can($request->user(), 'accounting.manage')) {
                return null;
            }
        }

        return ApiResponse::error('forbidden', 'Permission required.', 403);
    }

    private function dateString(mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return is_string($value) && $value !== '' ? $value : null;
    }
}
