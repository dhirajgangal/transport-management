<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\PartnerCurrentAccount;
use App\Domain\Accounting\Models\PartnerCurrentTransaction;
use App\Domain\Accounting\Services\AccountingAccess;
use App\Domain\Accounting\Services\PartnerCurrentAccountService;
use App\Domain\Fleet\Models\Partner;
use App\Domain\Shared\Services\IdempotencyService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Concerns\RetriesContention;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PartnerCurrentController extends Controller
{
    use RetriesContention;

    public function __construct(
        private readonly AccountingAccess $accountingAccess,
        private readonly OperationalAccess $ops,
        private readonly TenantContext $tenantContext,
        private readonly PartnerCurrentAccountService $current,
        private readonly IdempotencyService $idempotency,
    ) {}

    public function indexAccounts(Request $request): JsonResponse
    {
        if ($deny = $this->denyRead($request)) {
            return $deny;
        }

        $query = PartnerCurrentAccount::query()->orderBy('id');
        if ($request->filled('partner_id')) {
            $query->where('partner_id', $request->integer('partner_id'));
        }

        return ApiResponse::success([
            'partner_current_accounts' => $query->limit(200)->get()->map(fn (PartnerCurrentAccount $a) => [
                'id' => $a->id,
                'partner_id' => $a->partner_id,
                'name' => $a->name,
                'status' => $a->status,
                'opening_balance' => Money::toApiString($a->opening_balance),
                'opening_posted' => (bool) $a->opening_posted,
            ]),
        ]);
    }

    public function ensureAccount(Request $request): JsonResponse
    {
        if (! $this->accountingAccess->canManageCapital($request->user())) {
            return ApiResponse::error('forbidden', 'Capital manage required.', 403);
        }
        $data = $request->validate([
            'partner_id' => ['required', 'integer'],
            'name' => ['nullable', 'string', 'max:160'],
        ]);

        try {
            $account = $this->current->ensureAccount(
                (int) $this->tenantContext->companyId(),
                Partner::query()->findOrFail($data['partner_id']),
                $request->user(),
                $data['name'] ?? null,
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['partner_current_account' => [
            'id' => $account->id,
            'partner_id' => $account->partner_id,
            'name' => $account->name,
        ]], status: 201);
    }

    public function statement(Request $request, int $partnerCurrentAccount): JsonResponse
    {
        if ($deny = $this->denyRead($request)) {
            return $deny;
        }

        return ApiResponse::success([
            'current_statement' => $this->current->statement(
                (int) $this->tenantContext->companyId(),
                $partnerCurrentAccount,
            ),
        ]);
    }

    public function storeTransaction(Request $request): JsonResponse
    {
        if (! $this->accountingAccess->canManageCapital($request->user())) {
            return ApiResponse::error('forbidden', 'Capital manage required.', 403);
        }

        $data = $request->validate([
            'partner_id' => ['required', 'integer'],
            'transaction_type' => ['required', 'string'],
            'transaction_date' => ['required', 'date'],
            'amount' => ['required', 'string'],
            'payment_account_id' => ['nullable', 'integer'],
            'client_uuid' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), function () use ($request, $data): JsonResponse {
            try {
                $txn = $this->current->postTransaction([
                    ...$data,
                    'company_id' => (int) $this->tenantContext->companyId(),
                ], $request->user());
            } catch (AccountingException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
            }

            return ApiResponse::success(['partner_current_transaction' => [
                'id' => $txn->id,
                'partner_id' => $txn->partner_id,
                'transaction_type' => $txn->transaction_type->value,
                'amount' => Money::toApiString($txn->amount),
                'status' => $txn->status->value,
                'journal_entry_id' => $txn->journal_entry_id,
                'transaction_date' => DateValue::toDateString($txn->transaction_date),
            ]], status: 201);
        }));
    }

    public function reverseTransaction(Request $request, int $partnerCurrentTransaction): JsonResponse
    {
        if (! $this->accountingAccess->canManageCapital($request->user()) && ! $this->accountingAccess->canReverse($request->user())) {
            return ApiResponse::error('forbidden', 'Capital reverse required.', 403);
        }
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            $txn = $this->current->reverse(
                PartnerCurrentTransaction::query()->findOrFail($partnerCurrentTransaction),
                $data['reason'],
                $request->user(),
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['partner_current_transaction' => [
            'id' => $txn->id,
            'status' => $txn->status->value,
        ]]);
    }

    private function denyRead(Request $request): ?JsonResponse
    {
        if ($this->ops->isDriver($request->user())) {
            return ApiResponse::error('forbidden', 'Drivers cannot access partner current accounts.', 403);
        }
        if (! $this->accountingAccess->canReadCapital($request->user())) {
            return ApiResponse::error('forbidden', 'Capital read required.', 403);
        }

        return null;
    }
}
