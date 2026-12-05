<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domain\Accounting\Enums\AccountClassification;
use App\Domain\Accounting\Enums\NormalBalance;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Accounting\Services\AccountingAccess;
use App\Domain\Accounting\Services\ChartOfAccountsSeeder;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Api\V1\Operations\Concerns\PaginatesOperations;
use App\Http\Controllers\Controller;
use App\Http\Resources\Accounting\AccountResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    use PaginatesOperations;

    public function __construct(
        private readonly AccountingAccess $access,
        private readonly TenantContext $tenantContext,
        private readonly ChartOfAccountsSeeder $seeder,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $this->access->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting read requires accounting.read.', 403);
        }

        $query = Account::query()->orderBy('code');
        if ($request->filled('classification')) {
            $query->where('classification', $request->string('classification'));
        }
        if ($request->boolean('active_only', false)) {
            $query->where('is_active', true);
        }

        $perPage = min(100, max(1, (int) $request->input('per_page', 25)));
        $paginator = $query->paginate($perPage);

        return ApiResponse::success([
            'accounts' => AccountResource::collection($paginator->items())->resolve(),
        ], meta: $this->paginationMeta($paginator));
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->access->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting manage required.', 403);
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:160'],
            'name_hi' => ['nullable', 'string', 'max:160'],
            'name_gu' => ['nullable', 'string', 'max:160'],
            'classification' => ['required', Rule::enum(AccountClassification::class)],
            'normal_balance' => ['required', Rule::enum(NormalBalance::class)],
            // Only an asset can hold money.
            'cash_kind' => ['nullable', 'in:cash,petty_cash,bank', 'prohibited_unless:classification,asset'],
            'description' => ['nullable', 'string', 'max:500'],
            'parent_account_id' => ['nullable', 'integer'],
        ]);

        $companyId = (int) $this->tenantContext->companyId();

        if (Account::query()->where('company_id', $companyId)->where('code', $data['code'])->exists()) {
            return ApiResponse::error('validation_error', 'Account code already exists.', 422);
        }

        $account = Account::query()->create([
            'company_id' => $companyId,
            'code' => $data['code'],
            'name' => $data['name'],
            'name_hi' => $data['name_hi'] ?? null,
            'name_gu' => $data['name_gu'] ?? null,
            'classification' => $data['classification'],
            'cash_kind' => $data['cash_kind'] ?? null,
            'normal_balance' => $data['normal_balance'],
            'is_system' => false,
            'is_postable' => true,
            'is_active' => true,
            'parent_account_id' => $data['parent_account_id'] ?? null,
            'description' => $data['description'] ?? null,
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        $this->auditLogger->log('account.created', $request->user(), $companyId, $account);

        return ApiResponse::success([
            'account' => (new AccountResource($account))->resolve(),
        ], status: 201);
    }

    public function show(Request $request, int $account): JsonResponse
    {
        if (! $this->access->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting read requires accounting.read.', 403);
        }

        $model = Account::query()->findOrFail($account);

        return ApiResponse::success([
            'account' => (new AccountResource($model))->resolve(),
        ]);
    }

    /**
     * Marks a company's own asset ledger as Cash, Petty Cash or Bank, once. Journals, balances and
     * payment account mappings are not touched.
     */
    public function classifyCash(Request $request, int $account): JsonResponse
    {
        if (! $this->access->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting manage required.', 403);
        }
        $data = $request->validate(['cash_kind' => ['required', 'in:cash,petty_cash,bank']]);

        $model = DB::transaction(function () use ($account, $data, $request): ?Account {
            $model = Account::query()->lockForUpdate()->findOrFail($account);
            if ($model->cash_kind === $data['cash_kind']) {
                return $model;
            }
            $types = $data['cash_kind'] === 'bank' ? ['bank'] : ['cash'];
            if ($model->cash_kind !== null || $model->is_system || ! $model->is_active || ! $model->is_postable
                || $model->classification !== AccountClassification::Asset
                || PaymentAccount::query()->where('gl_account_id', $model->id)->whereNotIn('account_type', $types)->exists()) {
                return null;
            }
            $model->cash_kind = $data['cash_kind'];
            $model->updated_by = $request->user()->id;
            $model->save();
            $this->auditLogger->log('account.cash_classified', $request->user(), $model->company_id, $model);

            return $model;
        });

        if ($model === null) {
            return ApiResponse::error('ineligible_ledger_account', 'This ledger account cannot take that cash classification.', 422);
        }

        return ApiResponse::success(['account' => (new AccountResource($model))->resolve()]);
    }

    public function update(Request $request, int $account): JsonResponse
    {
        if (! $this->access->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting manage required.', 403);
        }

        $model = Account::query()->findOrFail($account);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'name_hi' => ['sometimes', 'nullable', 'string', 'max:160'],
            'name_gu' => ['sometimes', 'nullable', 'string', 'max:160'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'is_postable' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('is_active', $data) && $data['is_active'] === false && $model->lines()->exists()) {
            // Soft deactivate allowed; hard delete blocked separately.
        }

        $model->fill($data);
        $model->updated_by = $request->user()->id;
        $model->save();

        $this->auditLogger->log('account.updated', $request->user(), $model->company_id, $model);

        return ApiResponse::success([
            'account' => (new AccountResource($model->fresh()))->resolve(),
        ]);
    }

    public function destroy(Request $request, int $account): JsonResponse
    {
        if (! $this->access->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting manage required.', 403);
        }

        $model = Account::query()->findOrFail($account);
        if ($model->lines()->exists()) {
            return ApiResponse::error('validation_error', 'Cannot delete an account with posted journal lines.', 422);
        }
        if ($model->is_system) {
            return ApiResponse::error('validation_error', 'System accounts cannot be deleted.', 422);
        }

        $model->delete();
        $this->auditLogger->log('account.deleted', $request->user(), $model->company_id, $model);

        return ApiResponse::success(['deleted' => true]);
    }

    public function seed(Request $request): JsonResponse
    {
        if (! $this->access->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting manage required.', 403);
        }

        $companyId = (int) $this->tenantContext->companyId();
        $result = $this->seeder->seedForCompany($companyId, $request->user());

        return ApiResponse::success(['seed' => $result]);
    }
}
