<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domain\Accounting\Services\AccountingAccess;
use App\Domain\Accounting\Services\AccountingReconciliationService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReconciliationController extends Controller
{
    public function __construct(
        private readonly AccountingAccess $access,
        private readonly AccountingReconciliationService $reconciliation,
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function show(Request $request): JsonResponse
    {
        if (! $this->access->canReconcile($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting reconcile permission required.', 403);
        }

        $companyId = (int) $this->tenantContext->companyId();
        $report = $this->reconciliation->run($companyId);
        $this->auditLogger->log('accounting.reconcile_run', $request->user(), $companyId, null, [
            'status' => $report['status'],
        ]);

        return ApiResponse::success(['reconciliation' => $report]);
    }
}
