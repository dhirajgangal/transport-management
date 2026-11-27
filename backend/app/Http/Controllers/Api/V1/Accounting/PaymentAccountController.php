<?php

namespace App\Http\Controllers\Api\V1\Accounting;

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
            'name' => ['required', 'string', 'max:160'],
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
}
