<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domain\Accounting\Enums\RecognitionStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\PartyReceipt;
use App\Domain\Accounting\Models\Receivable;
use App\Domain\Accounting\Services\AccountingAccess;
use App\Domain\Accounting\Services\MasterOpeningBalanceService;
use App\Domain\Accounting\Services\PartyLedgerService;
use App\Domain\Accounting\Services\PartyReceiptService;
use App\Domain\Parties\Models\Party;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Resources\Accounting\JournalEntryResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PartyAccountingController extends Controller
{
    public function __construct(
        private readonly AccountingAccess $accountingAccess,
        private readonly OperationalAccess $ops,
        private readonly TenantContext $tenantContext,
        private readonly PartyLedgerService $ledgers,
        private readonly PartyReceiptService $receipts,
        private readonly MasterOpeningBalanceService $openings,
    ) {}

    public function ledger(Request $request, int $party): JsonResponse
    {
        if ($deny = $this->denyLedger($request)) {
            return $deny;
        }
        Party::query()->findOrFail($party);

        return ApiResponse::success([
            'ledger' => $this->ledgers->statement(
                (int) $this->tenantContext->companyId(),
                $party,
                $request->only(['from', 'to', 'vehicle_id', 'trip_id']),
            ),
        ]);
    }

    public function outstanding(Request $request, int $party): JsonResponse
    {
        if ($deny = $this->denyLedger($request)) {
            return $deny;
        }
        Party::query()->findOrFail($party);

        return ApiResponse::success([
            'outstanding' => $this->ledgers->outstanding((int) $this->tenantContext->companyId(), $party),
        ]);
    }

    public function receivables(Request $request, int $party): JsonResponse
    {
        if ($deny = $this->denyLedger($request)) {
            return $deny;
        }
        Party::query()->findOrFail($party);
        $rows = [];
        foreach (Receivable::query()
            ->where('party_id', $party)
            ->where('recognition_status', RecognitionStatus::Recognized)
            ->orderByDesc('id')
            ->get() as $r) {
            $rows[] = [
                'id' => $r->id,
                'trip_load_id' => $r->trip_load_id,
                'recognized_amount' => Money::toApiString($r->recognized_amount),
                'allocated_amount' => Money::toApiString($r->allocated_amount),
                'outstanding_amount' => Money::toApiString($r->outstanding_amount),
                'accounting_date' => DateValue::toDateString($r->accounting_date),
            ];
        }

        return ApiResponse::success(['receivables' => $rows]);
    }

    public function indexReceipts(Request $request): JsonResponse
    {
        if ($deny = $this->denyLedger($request)) {
            return $deny;
        }
        $query = PartyReceipt::query()->orderByDesc('id');
        if ($request->filled('party_id')) {
            $query->where('party_id', $request->integer('party_id'));
        }
        $rows = $query->limit(100)->get();

        return ApiResponse::success(['party_receipts' => $rows]);
    }

    public function storeReceipt(Request $request): JsonResponse
    {
        if (! $this->ops->can($request->user(), 'ledger.party.manage') && ! $this->accountingAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Party ledger manage required.', 403);
        }

        $data = $request->validate([
            'party_id' => ['required', 'integer'],
            'payment_account_id' => ['required', 'integer'],
            'receipt_date' => ['required', 'date'],
            'amount' => ['required', 'string'],
            'receipt_kind' => ['nullable', 'string'],
            'payment_method' => ['nullable', 'string', 'max:32'],
            'transaction_reference' => ['nullable', 'string', 'max:128'],
            'client_uuid' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
            'allocations' => ['nullable', 'array'],
            'allocations.*.receivable_id' => ['required_with:allocations', 'integer'],
            'allocations.*.amount' => ['required_with:allocations', 'string'],
        ]);

        try {
            $receipt = $this->receipts->create([
                ...$data,
                'company_id' => (int) $this->tenantContext->companyId(),
            ], $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['party_receipt' => $receipt], status: 201);
    }

    public function showReceipt(Request $request, int $partyReceipt): JsonResponse
    {
        if ($deny = $this->denyLedger($request)) {
            return $deny;
        }

        return ApiResponse::success([
            'party_receipt' => PartyReceipt::query()->findOrFail($partyReceipt),
        ]);
    }

    public function allocateReceipt(Request $request, int $partyReceipt): JsonResponse
    {
        if (! $this->ops->can($request->user(), 'ledger.party.manage') && ! $this->accountingAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Party ledger manage required.', 403);
        }
        $data = $request->validate([
            'receivable_id' => ['required', 'integer'],
            'amount' => ['required', 'string'],
        ]);
        $receipt = PartyReceipt::query()->findOrFail($partyReceipt);
        try {
            $updated = $this->receipts->allocate($receipt, (int) $data['receivable_id'], $data['amount'], $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['party_receipt' => $updated]);
    }

    public function reverseReceipt(Request $request, int $partyReceipt): JsonResponse
    {
        if (! $this->accountingAccess->canReverse($request->user()) && ! $this->ops->can($request->user(), 'ledger.party.manage')) {
            return ApiResponse::error('forbidden', 'Reverse permission required.', 403);
        }
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $receipt = PartyReceipt::query()->findOrFail($partyReceipt);
        try {
            $updated = $this->receipts->reverse($receipt, $data['reason'], $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['party_receipt' => $updated]);
    }

    public function previewOpening(Request $request, int $party): JsonResponse
    {
        if (! $this->accountingAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting manage required.', 403);
        }
        try {
            $preview = $this->openings->previewParty(Party::query()->findOrFail($party));
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['opening_balance_preview' => $preview]);
    }

    public function postOpening(Request $request, int $party): JsonResponse
    {
        if (! $this->accountingAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting manage required.', 403);
        }
        try {
            $entry = $this->openings->postParty(Party::query()->findOrFail($party), $request->user());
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
            return ApiResponse::error('forbidden', 'Drivers cannot access party ledgers.', 403);
        }
        if (! $this->ops->can($request->user(), 'ledger.party.manage') && ! $this->accountingAccess->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Party ledger access required.', 403);
        }

        return null;
    }
}
