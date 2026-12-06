<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domain\Accounting\Enums\RecognitionStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\PartyReceipt;
use App\Domain\Accounting\Models\Receivable;
use App\Domain\Accounting\Services\AccountingAccess;
use App\Domain\Accounting\Services\DocumentListing;
use App\Domain\Accounting\Services\MasterOpeningBalanceService;
use App\Domain\Accounting\Services\PartyLedgerService;
use App\Domain\Accounting\Services\PartyReceiptService;
use App\Domain\Accounting\Services\PostingIntent;
use App\Domain\Accounting\Support\CreditTerms;
use App\Domain\Parties\Models\Party;
use App\Domain\Shared\Services\IdempotencyService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Models\Trip;
use App\Http\Controllers\Concerns\RetriesContention;
use App\Http\Controllers\Controller;
use App\Http\Resources\Accounting\JournalEntryResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PartyAccountingController extends Controller
{
    use RetriesContention;

    public function __construct(
        private readonly AccountingAccess $accountingAccess,
        private readonly OperationalAccess $ops,
        private readonly TenantContext $tenantContext,
        private readonly PartyLedgerService $ledgers,
        private readonly PartyReceiptService $receipts,
        private readonly MasterOpeningBalanceService $openings,
        private readonly PostingIntent $intents,
        private readonly IdempotencyService $idempotency,
        private readonly DocumentListing $documents,
    ) {}

    public function ledger(Request $request, int $party): JsonResponse
    {
        if ($deny = $this->denyLedger($request)) {
            return $deny;
        }
        // History and balances stay readable after a party is archived.
        Party::withTrashed()->findOrFail($party);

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
        // History and balances stay readable after a party is archived.
        Party::withTrashed()->findOrFail($party);

        return ApiResponse::success([
            'outstanding' => $this->ledgers->outstanding((int) $this->tenantContext->companyId(), $party),
        ]);
    }

    public function receivables(Request $request, int $party): JsonResponse
    {
        if ($deny = $this->denyLedger($request)) {
            return $deny;
        }
        // History and balances stay readable after a party is archived.
        Party::withTrashed()->findOrFail($party);
        $rows = [];
        foreach (Receivable::query()
            ->where('party_id', $party)
            ->where('recognition_status', RecognitionStatus::Recognized)
            ->orderByDesc('id')
            ->get() as $r) {
            $rows[] = [
                'trip_number' => $r->trip_id === null ? null : Trip::query()->whereKey($r->trip_id)->value('trip_number'),
                'id' => $r->id,
                'trip_load_id' => $r->trip_load_id,
                'recognized_amount' => Money::toApiString($r->recognized_amount),
                'allocated_amount' => Money::toApiString($r->allocated_amount),
                'outstanding_amount' => Money::toApiString($r->outstanding_amount),
                'accounting_date' => DateValue::toDateString($r->accounting_date),
                'due_date' => DateValue::toDateString($r->due_date),
                'days_overdue' => CreditTerms::daysOverdue(DateValue::toDateString($r->due_date), CreditTerms::today()),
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
        $page = $this->documents->page($query, $request, 'receipt_date', 'party_id', Party::query());

        return ApiResponse::success(['party_receipts' => $page['rows'], 'has_more' => $page['has_more']]);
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
            'amount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?\z/'],
            'receipt_kind' => ['nullable', 'string'],
            'payment_method' => ['nullable', 'string', 'max:32'],
            'transaction_reference' => ['nullable', 'string', 'max:128'],
            'client_uuid' => ['required', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
            'allocations' => ['nullable', 'array'],
            'allocations.*.receivable_id' => ['required_with:allocations', 'integer'],
            'allocations.*.amount' => ['required_with:allocations', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?\z/'],
        ]);

        try {
            $receipt = $this->retryContention(fn () => $this->receipts->create([
                ...$data,
                'company_id' => (int) $this->tenantContext->companyId(),
            ], $request->user()));
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['party_receipt' => $receipt], status: 201);
    }

    public function showReceipt(Request $request, string $partyReceipt): JsonResponse
    {
        if (Str::isUuid($partyReceipt)) {
            return $this->showByClientUuid($request, $partyReceipt);
        }
        if (! ctype_digit($partyReceipt)) {
            abort(404);
        }
        if ($deny = $this->denyLedger($request)) {
            return $deny;
        }

        return ApiResponse::success([
            'party_receipt' => PartyReceipt::query()->findOrFail((int) $partyReceipt),
        ]);
    }

    public function showByClientUuid(Request $request, string $clientUuid): JsonResponse
    {
        if (! $this->ops->can($request->user(), 'ledger.party.manage') && ! $this->accountingAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Party ledger manage required.', 403);
        }

        $companyId = (int) $this->tenantContext->companyId();
        $document = PartyReceipt::query()->where('company_id', $companyId)->where('client_uuid', $clientUuid)->first();
        if ($document !== null) {
            return ApiResponse::success(['party_receipt' => $document]);
        }
        if ($this->intents->isCancelled($companyId, 'party_receipt', $clientUuid)) {
            $cancelled = PostingIntent::cancelled();

            return ApiResponse::error($cancelled->errorCode, $cancelled->getMessage(), $cancelled->status);
        }

        // True only now: a request still travelling can post later. Cancellation prevents that.
        return ApiResponse::error('posting_not_found', 'Nothing has been posted with this client_uuid.', 404);
    }

    public function cancelByClientUuid(Request $request, string $clientUuid): JsonResponse
    {
        if (! $this->ops->can($request->user(), 'ledger.party.manage') && ! $this->accountingAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Party ledger manage required.', 403);
        }

        $companyId = (int) $this->tenantContext->companyId();
        if ($this->retryContention(fn () => $this->intents->cancel($companyId, 'party_receipt', $clientUuid, $request->user()))) {
            return ApiResponse::success(['state' => 'cancelled', 'client_uuid' => $clientUuid]);
        }

        return ApiResponse::success([
            'state' => 'posted',
            'party_receipt' => PartyReceipt::query()->where('company_id', $companyId)->where('client_uuid', $clientUuid)->firstOrFail(),
        ]);
    }

    public function allocateReceipt(Request $request, int $partyReceipt): JsonResponse
    {
        if (! $this->ops->can($request->user(), 'ledger.party.manage') && ! $this->accountingAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Party ledger manage required.', 403);
        }
        $data = $request->validate([
            'receivable_id' => ['required', 'integer'],
            'amount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?\z/'],
            'client_uuid' => ['required', 'uuid'],
        ]);
        $receipt = PartyReceipt::query()->findOrFail($partyReceipt);
        try {
            return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), fn (): JsonResponse => ApiResponse::success([
                'party_receipt' => $this->receipts->allocate($receipt, (int) $data['receivable_id'], $data['amount'], $data['client_uuid'], $request->user()),
            ])));
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }
    }

    public function reverseReceipt(Request $request, int $partyReceipt): JsonResponse
    {
        if (! $this->accountingAccess->canReverse($request->user()) && ! $this->ops->can($request->user(), 'ledger.party.manage')) {
            return ApiResponse::error('forbidden', 'Reverse permission required.', 403);
        }
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $receipt = PartyReceipt::query()->findOrFail($partyReceipt);
        try {
            return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), fn (): JsonResponse => ApiResponse::success([
                'party_receipt' => $this->receipts->reverse($receipt, $data['reason'], $request->user()),
            ])));
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }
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
            $model = Party::query()->findOrFail($party);
            // Typed by the user; opening balances never get a due date on their own.
            $dueDate = $request->validate(['due_date' => ['nullable', 'date_format:Y-m-d']])['due_date'] ?? null;

            return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), fn (): JsonResponse => ApiResponse::success([
                'journal_entry' => (new JournalEntryResource($this->openings->postParty($model, $request->user(), $dueDate)->load('lines')))->resolve(),
            ], status: 201)));
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }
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
