<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domain\Accounting\Models\AccountingPeriod;
use App\Domain\Accounting\Services\AccountingAccess;
use App\Domain\Accounting\Services\AccountingPeriodService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Resources\Accounting\AccountingPeriodResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountingPeriodController extends Controller
{
    public function __construct(
        private readonly AccountingAccess $access,
        private readonly AccountingPeriodService $periods,
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $this->access->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting read requires accounting.read.', 403);
        }

        $rows = AccountingPeriod::query()->orderByDesc('starts_on')->limit(120)->get();

        return ApiResponse::success([
            'periods' => AccountingPeriodResource::collection($rows)->resolve(),
        ]);
    }

    public function ensure(Request $request): JsonResponse
    {
        if (! $this->access->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting manage required.', 403);
        }

        $data = $request->validate([
            'accounting_date' => ['required', 'date'],
        ]);

        $period = $this->periods->ensureMonthlyPeriod(
            (int) $this->tenantContext->companyId(),
            $data['accounting_date'],
            $request->user(),
        );

        return ApiResponse::success([
            'period' => (new AccountingPeriodResource($period))->resolve(),
        ]);
    }

    public function lock(Request $request, int $period): JsonResponse
    {
        if (! $this->access->canManage($request->user()) && ! app(OperationalAccess::class)->can($request->user(), 'period.lock')) {
            return ApiResponse::error('forbidden', 'Period lock permission required.', 403);
        }

        $model = AccountingPeriod::query()->findOrFail($period);
        $locked = $this->periods->lockPeriod($model, $request->user());
        $this->auditLogger->log('accounting_period.locked', $request->user(), $locked->company_id, $locked);

        return ApiResponse::success([
            'period' => (new AccountingPeriodResource($locked))->resolve(),
        ]);
    }
}
