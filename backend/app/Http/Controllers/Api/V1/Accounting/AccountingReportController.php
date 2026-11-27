<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Services\AccountingAccess;
use App\Domain\Accounting\Services\AgeingReportService;
use App\Domain\Accounting\Services\PaymentAccountStatementService;
use App\Domain\Accounting\Services\PaymentAccountTransferService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountingReportController extends Controller
{
    public function __construct(
        private readonly AccountingAccess $accountingAccess,
        private readonly OperationalAccess $ops,
        private readonly TenantContext $tenantContext,
        private readonly AgeingReportService $ageing,
        private readonly PaymentAccountStatementService $statements,
        private readonly PaymentAccountTransferService $transfers,
    ) {}

    public function receivables(Request $request): JsonResponse
    {
        if ($deny = $this->deny($request)) {
            return $deny;
        }

        return ApiResponse::success([
            'receivables_report' => $this->ageing->receivables(
                (int) $this->tenantContext->companyId(),
                $request->input('as_of'),
            ),
        ]);
    }

    public function payables(Request $request): JsonResponse
    {
        if ($deny = $this->deny($request)) {
            return $deny;
        }

        return ApiResponse::success([
            'payables_report' => $this->ageing->payables(
                (int) $this->tenantContext->companyId(),
                $request->input('as_of'),
            ),
        ]);
    }

    public function receivableAgeing(Request $request): JsonResponse
    {
        return $this->receivables($request);
    }

    public function payableAgeing(Request $request): JsonResponse
    {
        return $this->payables($request);
    }

    public function unallocated(Request $request): JsonResponse
    {
        if ($deny = $this->deny($request)) {
            return $deny;
        }

        return ApiResponse::success([
            'unallocated' => $this->ageing->unallocated((int) $this->tenantContext->companyId()),
        ]);
    }

    public function paymentAccountStatement(Request $request, int $paymentAccount): JsonResponse
    {
        if ($deny = $this->deny($request)) {
            return $deny;
        }

        return ApiResponse::success([
            'statement' => $this->statements->statement(
                (int) $this->tenantContext->companyId(),
                $paymentAccount,
                $request->input('from'),
                $request->input('to'),
            ),
        ]);
    }

    public function transfer(Request $request): JsonResponse
    {
        if (! $this->accountingAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting manage required.', 403);
        }
        $data = $request->validate([
            'from_payment_account_id' => ['required', 'integer'],
            'to_payment_account_id' => ['required', 'integer'],
            'transfer_date' => ['required', 'date'],
            'amount' => ['required', 'string'],
            'transaction_reference' => ['nullable', 'string', 'max:128'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        try {
            $transfer = $this->transfers->transfer([
                ...$data,
                'company_id' => (int) $this->tenantContext->companyId(),
            ], $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['transfer' => $transfer], status: 201);
    }

    private function deny(Request $request): ?JsonResponse
    {
        if ($this->ops->isDriver($request->user())) {
            return ApiResponse::error('forbidden', 'Drivers cannot access financial reports.', 403);
        }
        if (! $this->accountingAccess->canRead($request->user())
            && ! $this->ops->can($request->user(), 'ledger.party.manage')
            && ! $this->ops->can($request->user(), 'ledger.pump.manage')) {
            return ApiResponse::error('forbidden', 'Financial report access required.', 403);
        }

        return null;
    }
}
