<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Payable;
use App\Domain\Accounting\Models\PumpPayment;
use App\Domain\Accounting\Services\AccountingAccess;
use App\Domain\Accounting\Services\DieselPayableService;
use App\Domain\Accounting\Services\MasterOpeningBalanceService;
use App\Domain\Accounting\Services\PumpLedgerService;
use App\Domain\Accounting\Services\PumpPaymentService;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Fuel\Models\FuelPump;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Resources\Accounting\JournalEntryResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PumpAccountingController extends Controller
{
    public function __construct(
        private readonly AccountingAccess $accountingAccess,
        private readonly OperationalAccess $ops,
        private readonly TenantContext $tenantContext,
        private readonly PumpLedgerService $ledgers,
        private readonly PumpPaymentService $payments,
        private readonly DieselPayableService $dieselPayables,
        private readonly MasterOpeningBalanceService $openings,
    ) {}

    public function ledger(Request $request, int $fuelPump): JsonResponse
    {
        if ($deny = $this->denyLedger($request)) {
            return $deny;
        }
        FuelPump::query()->findOrFail($fuelPump);

        return ApiResponse::success([
            'ledger' => $this->ledgers->statement(
                (int) $this->tenantContext->companyId(),
                $fuelPump,
                $request->only(['from', 'to', 'vehicle_id']),
            ),
        ]);
    }

    public function outstanding(Request $request, int $fuelPump): JsonResponse
    {
        if ($deny = $this->denyLedger($request)) {
            return $deny;
        }
        FuelPump::query()->findOrFail($fuelPump);
        $rows = [];
        foreach (Payable::query()
            ->where('fuel_pump_id', $fuelPump)
            ->where('affects_payable', true)
            ->where('outstanding_amount', '>', 0)
            ->orderBy('accounting_date')
            ->get() as $p) {
            $rows[] = [
                'id' => $p->id,
                'amount' => Money::toApiString($p->amount),
                'outstanding_amount' => Money::toApiString($p->outstanding_amount),
                'accounting_date' => DateValue::toDateString($p->accounting_date),
            ];
        }

        $total = '0.00';
        foreach ($rows as $row) {
            $total = Money::add($total, $row['outstanding_amount']);
        }

        return ApiResponse::success([
            'outstanding' => [
                'fuel_pump_id' => $fuelPump,
                'payables' => $rows,
                'total_outstanding' => $total,
            ],
        ]);
    }

    public function payables(Request $request, int $fuelPump): JsonResponse
    {
        if ($deny = $this->denyLedger($request)) {
            return $deny;
        }
        FuelPump::query()->findOrFail($fuelPump);
        $rows = Payable::query()->where('fuel_pump_id', $fuelPump)->orderByDesc('id')->limit(100)->get();

        return ApiResponse::success(['payables' => $rows]);
    }

    public function indexPayments(Request $request): JsonResponse
    {
        if ($deny = $this->denyLedger($request)) {
            return $deny;
        }
        $query = PumpPayment::query()->orderByDesc('id');
        if ($request->filled('fuel_pump_id')) {
            $query->where('fuel_pump_id', $request->integer('fuel_pump_id'));
        }

        return ApiResponse::success(['pump_payments' => $query->limit(100)->get()]);
    }

    public function storePayment(Request $request): JsonResponse
    {
        if (! $this->ops->can($request->user(), 'ledger.pump.manage') && ! $this->accountingAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Pump ledger manage required.', 403);
        }
        $data = $request->validate([
            'fuel_pump_id' => ['required', 'integer'],
            'payment_account_id' => ['required', 'integer'],
            'payment_date' => ['required', 'date'],
            'amount' => ['required', 'string'],
            'payment_method' => ['nullable', 'string', 'max:32'],
            'transaction_reference' => ['nullable', 'string', 'max:128'],
            'client_uuid' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
            'allocations' => ['nullable', 'array'],
            'allocations.*.payable_id' => ['required_with:allocations', 'integer'],
            'allocations.*.amount' => ['required_with:allocations', 'string'],
        ]);
        try {
            $payment = $this->payments->create([
                ...$data,
                'company_id' => (int) $this->tenantContext->companyId(),
            ], $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['pump_payment' => $payment], status: 201);
    }

    public function showPayment(Request $request, int $pumpPayment): JsonResponse
    {
        if ($deny = $this->denyLedger($request)) {
            return $deny;
        }

        return ApiResponse::success(['pump_payment' => PumpPayment::query()->findOrFail($pumpPayment)]);
    }

    public function allocatePayment(Request $request, int $pumpPayment): JsonResponse
    {
        if (! $this->ops->can($request->user(), 'ledger.pump.manage') && ! $this->accountingAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Pump ledger manage required.', 403);
        }
        $data = $request->validate([
            'payable_id' => ['required', 'integer'],
            'amount' => ['required', 'string'],
        ]);
        try {
            $updated = $this->payments->allocate(
                PumpPayment::query()->findOrFail($pumpPayment),
                (int) $data['payable_id'],
                $data['amount'],
                $request->user(),
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['pump_payment' => $updated]);
    }

    public function reversePayment(Request $request, int $pumpPayment): JsonResponse
    {
        if (! $this->accountingAccess->canReverse($request->user()) && ! $this->ops->can($request->user(), 'ledger.pump.manage')) {
            return ApiResponse::error('forbidden', 'Reverse permission required.', 403);
        }
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        try {
            $updated = $this->payments->reverse(
                PumpPayment::query()->findOrFail($pumpPayment),
                $data['reason'],
                $request->user(),
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['pump_payment' => $updated]);
    }

    public function postDiesel(Request $request, int $dieselEntry): JsonResponse
    {
        if (! $this->ops->can($request->user(), 'ledger.pump.manage') && ! $this->accountingAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Pump ledger manage required.', 403);
        }
        $data = $request->validate([
            'payment_account_id' => ['nullable', 'integer'],
        ]);
        try {
            $payable = $this->dieselPayables->postDieselEntry(
                DieselEntry::query()->findOrFail($dieselEntry),
                $request->user(),
                $data['payment_account_id'] ?? null,
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['payable' => $payable], status: 201);
    }

    public function previewOpening(Request $request, int $fuelPump): JsonResponse
    {
        if (! $this->accountingAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting manage required.', 403);
        }
        try {
            $preview = $this->openings->previewPump(FuelPump::query()->findOrFail($fuelPump));
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['opening_balance_preview' => $preview]);
    }

    public function postOpening(Request $request, int $fuelPump): JsonResponse
    {
        if (! $this->accountingAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting manage required.', 403);
        }
        try {
            $entry = $this->openings->postPump(FuelPump::query()->findOrFail($fuelPump), $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success([
            'journal_entry' => (new JournalEntryResource($entry->load('lines')))->resolve(),
        ], status: 201);
    }

    private function denyLedger(Request $request): ?JsonResponse
    {
        if ($this->ops->isDriver($request->user())) {
            return ApiResponse::error('forbidden', 'Drivers cannot access pump ledgers.', 403);
        }
        if (! $this->ops->can($request->user(), 'ledger.pump.manage') && ! $this->accountingAccess->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Pump ledger access required.', 403);
        }

        return null;
    }
}
