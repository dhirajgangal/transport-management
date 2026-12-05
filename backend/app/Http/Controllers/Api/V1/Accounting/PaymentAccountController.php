<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domain\Accounting\Enums\AccountClassification;
use App\Domain\Accounting\Enums\PaymentAccountType;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Accounting\Services\AccountingAccess;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Resources\Accounting\PaymentAccountResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PaymentAccountController extends Controller
{
    public function __construct(
        private readonly AccountingAccess $access,
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $this->access->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting read requires accounting.read.', 403);
        }

        $rows = PaymentAccount::query()->orderBy('name')->get();

        return ApiResponse::success([
            'payment_accounts' => PaymentAccountResource::collection($rows)->resolve(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->access->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting manage required.', 403);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160', Rule::unique('payment_accounts')->where('company_id', $this->tenantContext->companyId())],
            'account_type' => ['required', Rule::enum(PaymentAccountType::class)],
            'gl_account_id' => ['required', 'integer'],
            'bank_name' => ['nullable', 'string', 'max:160'],
            'masked_account_number' => ['nullable', 'string', 'max:32'],
            'ifsc_masked' => ['nullable', 'string', 'max:32'],
            'is_default' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $companyId = (int) $this->tenantContext->companyId();
        $gl = Account::query()->where('company_id', $companyId)->whereKey($data['gl_account_id'])->firstOrFail();

        // Eligibility comes from the ledger account's classification, never from its name.
        $kinds = $data['account_type'] === PaymentAccountType::Cash->value ? ['cash', 'petty_cash'] : ['bank'];
        if ($gl->classification !== AccountClassification::Asset || ! in_array($gl->cash_kind, $kinds, true) || ! $gl->is_active || ! $gl->is_postable) {
            return ApiResponse::error('ineligible_ledger_account', 'Choose an active Cash, Petty Cash or Bank ledger account that matches the account type.', 422);
        }

        $payment = PaymentAccount::query()->create([
            'company_id' => $companyId,
            'name' => $data['name'],
            'account_type' => $data['account_type'],
            'gl_account_id' => $gl->id,
            'currency' => 'INR',
            'status' => 'active',
            'bank_name' => $data['bank_name'] ?? null,
            'masked_account_number' => $data['masked_account_number'] ?? null,
            'ifsc_masked' => $data['ifsc_masked'] ?? null,
            'is_default' => (bool) ($data['is_default'] ?? false),
            'notes' => $data['notes'] ?? null,
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        $this->auditLogger->log('payment_account.created', $request->user(), $companyId, $payment);

        return ApiResponse::success([
            'payment_account' => (new PaymentAccountResource($payment))->resolve(),
        ], status: 201);
    }

    /** The type and ledger account never change, so recorded history keeps its meaning. */
    public function update(Request $request, int $paymentAccount): JsonResponse
    {
        if (! $this->access->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting manage required.', 403);
        }

        $companyId = (int) $this->tenantContext->companyId();
        $row = PaymentAccount::query()->where('company_id', $companyId)->whereKey($paymentAccount)->firstOrFail();
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160', Rule::unique('payment_accounts')->where('company_id', $companyId)->ignore($row->id)],
            'bank_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'masked_account_number' => ['sometimes', 'nullable', 'string', 'max:32'],
            'ifsc_masked' => ['sometimes', 'nullable', 'string', 'max:32'],
            'is_default' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
            'status' => ['sometimes', 'in:active,archived'],
        ]);
        if (($data['status'] ?? null) === 'archived') {
            $data['is_default'] = false;
        }
        $row->fill($data + ['updated_by' => $request->user()->id])->save();
        $this->auditLogger->log('payment_account.updated', $request->user(), $companyId, $row);

        return ApiResponse::success(['payment_account' => (new PaymentAccountResource($row))->resolve()]);
    }
}
