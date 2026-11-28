<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\PaymentAccountTransfer;
use App\Domain\Accounting\Services\AccountingAccess;
use App\Domain\Accounting\Services\AgeingReportService;
use App\Domain\Accounting\Services\PaymentAccountStatementService;
use App\Domain\Accounting\Services\PaymentAccountTransferService;
use App\Domain\Shared\Services\IdempotencyService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PDOException;
use Throwable;

class AccountingReportController extends Controller
{
    private const TRANSFER_ATTEMPTS = 10;

    public function __construct(
        private readonly AccountingAccess $accountingAccess,
        private readonly OperationalAccess $ops,
        private readonly TenantContext $tenantContext,
        private readonly AgeingReportService $ageing,
        private readonly PaymentAccountStatementService $statements,
        private readonly PaymentAccountTransferService $transfers,
        private readonly IdempotencyService $idempotency,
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
            'client_uuid' => ['required', 'uuid'],
            'from_payment_account_id' => ['required', 'integer'],
            'to_payment_account_id' => ['required', 'integer'],
            'transfer_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?\z/'],
            'transaction_reference' => ['nullable', 'string', 'max:128'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        // Only a posted transfer is stored against the key. Failures throw out of the transaction.
        $post = fn (): JsonResponse => $this->idempotency->handle(
            $request,
            $request->user(),
            fn (): JsonResponse => ApiResponse::success(['transfer' => $this->transfers->transfer([
                ...$data,
                'company_id' => (int) $this->tenantContext->companyId(),
            ], $request->user())], status: 201),
        );
        try {
            return $this->retryContention($post);
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }
    }

    /**
     * Whether a transfer intent has posted. Reads only. A client may treat only `transfer_not_found`
     * as "not posted": an unknown route also answers 404.
     */
    public function showTransfer(Request $request, string $clientUuid): JsonResponse
    {
        if (! $this->accountingAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting manage required.', 403);
        }

        $transfer = PaymentAccountTransfer::query()
            ->where('company_id', (int) $this->tenantContext->companyId())
            ->where('client_uuid', $clientUuid)
            ->first();

        if ($transfer === null) {
            if ($this->transfers->isCancelled((int) $this->tenantContext->companyId(), $clientUuid)) {
                $cancelled = PaymentAccountTransferService::cancelled();

                return ApiResponse::error($cancelled->errorCode, $cancelled->getMessage(), $cancelled->status);
            }

            // True only now: a request still travelling can post later. Cancellation prevents that.
            return ApiResponse::error('transfer_not_found', 'No transfer has been posted with this client_uuid.', 404);
        }

        return ApiResponse::success(['transfer' => $transfer]);
    }

    /** Makes sure a transfer intent never posts, or reports that it already has. */
    public function cancelTransfer(Request $request, string $clientUuid): JsonResponse
    {
        if (! $this->accountingAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting manage required.', 403);
        }

        $transfer = $this->retryContention(fn (): ?PaymentAccountTransfer => $this->transfers->cancel(
            (int) $this->tenantContext->companyId(),
            $clientUuid,
            $request->user(),
        ));

        return ApiResponse::success($transfer === null
            ? ['state' => 'cancelled', 'client_uuid' => $clientUuid]
            : ['state' => 'posted', 'client_uuid' => $clientUuid, 'transfer' => $transfer]);
    }

    /**
     * Concurrent submissions can deadlock or hit a unique index. Each retry is a new transaction, so
     * it either writes or reads what the winner committed. The random delay stops the same requests
     * colliding again. A lock wait timeout is not retried: each attempt could block for the server's
     * full timeout.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function retryContention(callable $work): mixed
    {
        return retry(
            self::TRANSFER_ATTEMPTS,
            $work,
            fn (int $attempt): int => random_int(5, 25) * $attempt,
            fn (Throwable $e): bool => $e instanceof UniqueConstraintViolationException
                || $this->isDeadlock($e),
        );
    }

    /** MySQL error 1213. A nested transaction wraps it, so the whole exception chain is checked. */
    private function isDeadlock(Throwable $e): bool
    {
        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof PDOException && ($cause->errorInfo[1] ?? null) === 1213) {
                return true;
            }
        }

        return false;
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
