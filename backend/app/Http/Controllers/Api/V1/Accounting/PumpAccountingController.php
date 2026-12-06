<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Payable;
use App\Domain\Accounting\Models\PumpPayment;
use App\Domain\Accounting\Services\AccountingAccess;
use App\Domain\Accounting\Services\DieselPayableService;
use App\Domain\Accounting\Services\DocumentListing;
use App\Domain\Accounting\Services\MasterOpeningBalanceService;
use App\Domain\Accounting\Services\PostingIntent;
use App\Domain\Accounting\Services\PumpLedgerService;
use App\Domain\Accounting\Services\PumpPaymentService;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Fuel\Models\FuelPump;
use App\Domain\Shared\Services\IdempotencyService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Concerns\RetriesContention;
use App\Http\Controllers\Controller;
use App\Http\Resources\Accounting\JournalEntryResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PumpAccountingController extends Controller
{
    use RetriesContention;

    public function __construct(
        private readonly AccountingAccess $accountingAccess,
        private readonly OperationalAccess $ops,
        private readonly TenantContext $tenantContext,
        private readonly PumpLedgerService $ledgers,
        private readonly PumpPaymentService $payments,
        private readonly DieselPayableService $dieselPayables,
        private readonly MasterOpeningBalanceService $openings,
        private readonly PostingIntent $intents,
        private readonly IdempotencyService $idempotency,
        private readonly DocumentListing $documents,
    ) {}

    public function ledger(Request $request, int $fuelPump): JsonResponse
    {
        if ($deny = $this->denyLedger($request)) {
            return $deny;
        }
        FuelPump::withTrashed()->findOrFail($fuelPump);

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
        FuelPump::withTrashed()->findOrFail($fuelPump);
        $rows = [];
        foreach (Payable::query()
            ->where('fuel_pump_id', $fuelPump)
            ->where('affects_payable', true)
            ->where('outstanding_amount', '>', 0)
            ->orderBy('accounting_date')
            ->orderBy('id')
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
        FuelPump::withTrashed()->findOrFail($fuelPump);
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
        $page = $this->documents->page($query, $request, 'payment_date', 'fuel_pump_id', FuelPump::query());

        return ApiResponse::success(['pump_payments' => $page['rows'], 'has_more' => $page['has_more']]);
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
            'amount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?\z/'],
            'payment_method' => ['nullable', 'string', 'max:32'],
            'transaction_reference' => ['nullable', 'string', 'max:128'],
            'client_uuid' => ['required', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
            'allocations' => ['nullable', 'array'],
            'allocations.*.payable_id' => ['required_with:allocations', 'integer'],
            'allocations.*.amount' => ['required_with:allocations', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?\z/'],
        ]);
        try {
            $payment = $this->retryContention(fn () => $this->payments->create([
                ...$data,
                'company_id' => (int) $this->tenantContext->companyId(),
            ], $request->user()));
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['pump_payment' => $payment], status: 201);
    }

    public function showPayment(Request $request, string $pumpPayment): JsonResponse
    {
        if (Str::isUuid($pumpPayment)) {
            return $this->showByClientUuid($request, $pumpPayment);
        }
        if (! ctype_digit($pumpPayment)) {
            abort(404);
        }
        if ($deny = $this->denyLedger($request)) {
            return $deny;
        }

        return ApiResponse::success(['pump_payment' => PumpPayment::query()->findOrFail((int) $pumpPayment)]);
    }

    public function showByClientUuid(Request $request, string $clientUuid): JsonResponse
    {
        if (! $this->ops->can($request->user(), 'ledger.pump.manage') && ! $this->accountingAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Pump ledger manage required.', 403);
        }

        $companyId = (int) $this->tenantContext->companyId();
        $document = PumpPayment::query()->where('company_id', $companyId)->where('client_uuid', $clientUuid)->first();
        if ($document !== null) {
            return ApiResponse::success(['pump_payment' => $document]);
        }
        if ($this->intents->isCancelled($companyId, 'pump_payment', $clientUuid)) {
            $cancelled = PostingIntent::cancelled();

            return ApiResponse::error($cancelled->errorCode, $cancelled->getMessage(), $cancelled->status);
        }

        // True only now: a request still travelling can post later. Cancellation prevents that.
        return ApiResponse::error('posting_not_found', 'Nothing has been posted with this client_uuid.', 404);
    }

    public function cancelByClientUuid(Request $request, string $clientUuid): JsonResponse
    {
        if (! $this->ops->can($request->user(), 'ledger.pump.manage') && ! $this->accountingAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Pump ledger manage required.', 403);
        }

        $companyId = (int) $this->tenantContext->companyId();
        if ($this->retryContention(fn () => $this->intents->cancel($companyId, 'pump_payment', $clientUuid, $request->user()))) {
            return ApiResponse::success(['state' => 'cancelled', 'client_uuid' => $clientUuid]);
        }

        return ApiResponse::success([
            'state' => 'posted',
            'pump_payment' => PumpPayment::query()->where('company_id', $companyId)->where('client_uuid', $clientUuid)->firstOrFail(),
        ]);
    }

    public function allocatePayment(Request $request, int $pumpPayment): JsonResponse
    {
        if (! $this->ops->can($request->user(), 'ledger.pump.manage') && ! $this->accountingAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Pump ledger manage required.', 403);
        }
        $data = $request->validate([
            'payable_id' => ['required', 'integer'],
            'amount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?\z/'],
            'client_uuid' => ['required', 'uuid'],
        ]);
        try {
            $payment = PumpPayment::query()->findOrFail($pumpPayment);

            return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), fn (): JsonResponse => ApiResponse::success([
                'pump_payment' => $this->payments->allocate($payment, (int) $data['payable_id'], $data['amount'], $data['client_uuid'], $request->user()),
            ])));
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }
    }

    public function reversePayment(Request $request, int $pumpPayment): JsonResponse
    {
        if (! $this->accountingAccess->canReverse($request->user()) && ! $this->ops->can($request->user(), 'ledger.pump.manage')) {
            return ApiResponse::error('forbidden', 'Reverse permission required.', 403);
        }
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        try {
            $payment = PumpPayment::query()->findOrFail($pumpPayment);

            return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), fn (): JsonResponse => ApiResponse::success([
                'pump_payment' => $this->payments->reverse($payment, $data['reason'], $request->user()),
            ])));
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }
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
            $model = FuelPump::query()->findOrFail($fuelPump);

            return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), fn (): JsonResponse => ApiResponse::success([
                'journal_entry' => (new JournalEntryResource($this->openings->postPump($model, $request->user())->load('lines')))->resolve(),
            ], status: 201)));
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }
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
