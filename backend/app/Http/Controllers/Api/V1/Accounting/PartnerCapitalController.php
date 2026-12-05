<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\CapitalTransaction;
use App\Domain\Accounting\Models\PartnerCapitalAccount;
use App\Domain\Accounting\Services\AccountingAccess;
use App\Domain\Accounting\Services\PartnerCapitalService;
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

class PartnerCapitalController extends Controller
{
    use RetriesContention;

    public function __construct(
        private readonly AccountingAccess $accountingAccess,
        private readonly OperationalAccess $ops,
        private readonly TenantContext $tenantContext,
        private readonly PartnerCapitalService $capital,
        private readonly IdempotencyService $idempotency,
    ) {}

    public function indexAccounts(Request $request): JsonResponse
    {
        if ($deny = $this->denyRead($request)) {
            return $deny;
        }

        $query = PartnerCapitalAccount::query()->orderBy('id');
        if ($request->filled('partner_id')) {
            $query->where('partner_id', $request->integer('partner_id'));
        }

        return ApiResponse::success([
            'partner_capital_accounts' => $query->limit(200)->get()->map(fn (PartnerCapitalAccount $a) => $this->serializeAccount($a)),
        ]);
    }

    public function ensureAccount(Request $request): JsonResponse
    {
        if (! $this->accountingAccess->canManageCapital($request->user())) {
            return ApiResponse::error('forbidden', 'Capital manage required.', 403);
        }

        $data = $request->validate([
            'partner_id' => ['required', 'integer'],
            'vehicle_id' => ['nullable', 'integer'],
            'name' => ['nullable', 'string', 'max:160'],
        ]);

        try {
            $account = $this->capital->ensureAccount(
                (int) $this->tenantContext->companyId(),
                Partner::query()->findOrFail($data['partner_id']),
                $data['vehicle_id'] ?? null,
                $request->user(),
                $data['name'] ?? null,
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['partner_capital_account' => $this->serializeAccount($account)], status: 201);
    }

    public function statement(Request $request, int $partnerCapitalAccount): JsonResponse
    {
        if ($deny = $this->denyRead($request)) {
            return $deny;
        }

        return ApiResponse::success([
            'capital_statement' => $this->capital->statement(
                (int) $this->tenantContext->companyId(),
                $partnerCapitalAccount,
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
            'vehicle_id' => ['nullable', 'integer'],
            'transaction_type' => ['required', 'string'],
            'transaction_date' => ['required', 'date'],
            'amount' => ['required', 'string'],
            'payment_account_id' => ['nullable', 'integer'],
            'client_uuid' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), function () use ($request, $data): JsonResponse {
            try {
                $txn = $this->capital->postTransaction([
                    ...$data,
                    'company_id' => (int) $this->tenantContext->companyId(),
                ], $request->user());
            } catch (AccountingException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
            }

            return ApiResponse::success(['capital_transaction' => $this->serializeTxn($txn)], status: 201);
        }));
    }

    public function reverseTransaction(Request $request, int $capitalTransaction): JsonResponse
    {
        if (! $this->accountingAccess->canManageCapital($request->user()) && ! $this->accountingAccess->canReverse($request->user())) {
            return ApiResponse::error('forbidden', 'Capital reverse required.', 403);
        }
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            $txn = $this->capital->reverse(
                CapitalTransaction::query()->findOrFail($capitalTransaction),
                $data['reason'],
                $request->user(),
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['capital_transaction' => $this->serializeTxn($txn)]);
    }

    private function denyRead(Request $request): ?JsonResponse
    {
        if ($this->ops->isDriver($request->user())) {
            return ApiResponse::error('forbidden', 'Drivers cannot access partner capital.', 403);
        }
        if (! $this->accountingAccess->canReadCapital($request->user())) {
            return ApiResponse::error('forbidden', 'Capital read required.', 403);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeAccount(PartnerCapitalAccount $a): array
    {
        return [
            'id' => $a->id,
            'partner_id' => $a->partner_id,
            'vehicle_id' => $a->vehicle_id,
            'scope_key' => $a->scope_key,
            'name' => $a->name,
            'status' => $a->status,
            'opening_balance' => Money::toApiString($a->opening_balance),
            'opening_balance_date' => DateValue::toDateString($a->opening_balance_date),
            'opening_posted' => (bool) $a->opening_posted,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeTxn(CapitalTransaction $t): array
    {
        return [
            'id' => $t->id,
            'partner_capital_account_id' => $t->partner_capital_account_id,
            'partner_id' => $t->partner_id,
            'vehicle_id' => $t->vehicle_id,
            'transaction_type' => $t->transaction_type->value,
            'transaction_date' => DateValue::toDateString($t->transaction_date),
            'amount' => Money::toApiString($t->amount),
            'status' => $t->status->value,
            'journal_entry_id' => $t->journal_entry_id,
            'payment_account_id' => $t->payment_account_id,
            'notes' => $t->notes,
        ];
    }
}
