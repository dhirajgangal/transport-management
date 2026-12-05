<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\FastagAccount;
use App\Domain\Accounting\Services\AccountingAccess;
use App\Domain\Accounting\Services\FastagAccountService;
use App\Domain\Fastag\Models\FastagBalanceCheck;
use App\Domain\Fastag\Models\FastagReconciliationLink;
use App\Domain\Fastag\Services\FastagReconciliationService;
use App\Domain\Fastag\Services\FastagSyncEngine;
use App\Domain\Fastag\Services\FastagWalletReconciliationService;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\Shared\Services\IdempotencyService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Concerns\RetriesContention;
use App\Http\Controllers\Controller;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FastagReconciliationController extends Controller
{
    use RetriesContention;

    public function __construct(
        private readonly AccountingAccess $access,
        private readonly TenantContext $tenant,
        private readonly FastagReconciliationService $recon,
        private readonly FastagWalletReconciliationService $wallet,
        private readonly FastagSyncEngine $sync,
        private readonly FastagAccountService $accounts,
        private readonly IdempotencyService $idempotency,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function balanceChecks(Request $request, int $fastagAccount): JsonResponse
    {
        if ($deny = $this->denyRead($request)) {
            return $deny;
        }
        $account = FastagAccount::query()->where('company_id', $this->tenant->companyId())->whereKey($fastagAccount)->firstOrFail();

        return ApiResponse::success(['balance_checks' => FastagBalanceCheck::query()
            ->where('fastag_account_id', $account->id)->orderByDesc('as_of_date')->orderByDesc('id')->limit(50)->get()
            ->map(fn (FastagBalanceCheck $c): array => $this->checkPayload($c))]);
    }

    /** Records what the provider showed beside the book balance. A difference is never adjusted here. */
    public function storeBalanceCheck(Request $request, int $fastagAccount): JsonResponse
    {
        if ($deny = $this->denyManage($request)) {
            return $deny;
        }
        $companyId = (int) $this->tenant->companyId();
        $data = $request->validate([
            'as_of_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Kolkata')->toDateString()],
            'provider_balance' => ['required', 'decimal:0,2', 'min:0'],
            'evidence_reference' => ['required', 'string', 'max:255'],
            'attachment_id' => ['nullable', 'integer', Rule::exists('attachments', 'id')->where('company_id', $companyId)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $account = FastagAccount::query()->where('company_id', $companyId)->whereKey($fastagAccount)->firstOrFail();

        return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $account, $companyId): JsonResponse {
            $book = Money::toApiString($account->opening_balance ?? '0');
            foreach ($this->accounts->statement($companyId, $account->id)['transactions'] as $txn) {
                if ($txn['date'] <= $data['as_of_date']) {
                    $book = $txn['running_balance'];
                }
            }
            $provider = Money::toApiString($data['provider_balance']);
            $check = FastagBalanceCheck::query()->create([
                'company_id' => $companyId,
                'fastag_account_id' => $account->id,
                'as_of_date' => $data['as_of_date'],
                'provider_balance' => $provider,
                'book_balance' => $book,
                'difference' => Money::subtract($provider, $book),
                'evidence_reference' => $data['evidence_reference'],
                'attachment_id' => $data['attachment_id'] ?? null,
                'note' => $data['note'] ?? null,
                'created_by' => $request->user()->id,
            ]);
            $latest = $account->provider_verified_balance_at;
            if ($latest === null || $latest->toDateString() <= $data['as_of_date']) {
                $account->forceFill(['provider_verified_balance' => $provider, 'provider_verified_balance_at' => $data['as_of_date']])->save();
            }
            $this->auditLogger->log('fastag.balance_checked', $request->user(), $companyId, $check);

            return ApiResponse::success(['balance_check' => $this->checkPayload($check)], status: 201);
        }));
    }

    /** @return array<string, mixed> */
    private function checkPayload(FastagBalanceCheck $c): array
    {
        return [
            'id' => $c->id,
            'as_of_date' => DateValue::toDateString($c->as_of_date),
            'provider_balance' => Money::toApiString($c->provider_balance),
            'book_balance' => Money::toApiString($c->book_balance),
            'difference' => Money::toApiString($c->difference),
            'evidence_reference' => $c->evidence_reference,
            'attachment_id' => $c->attachment_id,
            'note' => $c->note,
        ];
    }

    public function sync(Request $request, int $connection): JsonResponse
    {
        if ($deny = $this->denyManage($request)) {
            return $deny;
        }
        $data = $request->validate([
            'idempotency_key' => ['nullable', 'string', 'max:191'],
            'max_pages' => ['nullable', 'integer', 'min:1', 'max:20'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        try {
            $run = $this->sync->syncConnection(
                (int) $this->tenant->companyId(),
                $connection,
                $request->user(),
                $data,
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success([
            'sync_run' => [
                'id' => $run->id,
                'uuid' => $run->uuid,
                'status' => $run->status,
                'fetched_count' => $run->fetched_count,
                'staged_count' => $run->staged_count,
                'duplicate_count' => $run->duplicate_count,
                'journal_created_count' => $run->journal_created_count,
                'next_cursor' => $run->next_cursor,
                'summary' => $run->summary,
            ],
        ], status: 201);
    }

    public function syncRuns(Request $request): JsonResponse
    {
        if ($deny = $this->denyRead($request)) {
            return $deny;
        }
        $connectionId = $request->integer('fastag_connection_id') ?: null;
        $runs = $this->sync->listRuns((int) $this->tenant->companyId(), $connectionId);

        return ApiResponse::success([
            'sync_runs' => array_map(fn ($r) => [
                'id' => $r->id,
                'uuid' => $r->uuid,
                'status' => $r->status,
                'run_type' => $r->run_type,
                'fetched_count' => $r->fetched_count,
                'staged_count' => $r->staged_count,
                'journal_created_count' => $r->journal_created_count,
                'started_at' => $this->asIso($r->started_at),
                'finished_at' => $this->asIso($r->finished_at),
            ], $runs),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        if ($deny = $this->denyRead($request)) {
            return $deny;
        }
        $filters = $request->validate([
            'reconciliation_status' => ['nullable', 'string', 'max:32'],
            'fastag_account_id' => ['nullable', 'integer'],
            'statement_import_id' => ['nullable', 'integer'],
        ]);

        return ApiResponse::success([
            'staged_transactions' => $this->recon->list((int) $this->tenant->companyId(), $filters),
            'contract' => $this->recon->contract(),
        ]);
    }

    public function suggestIndividual(Request $request, int $staged): JsonResponse
    {
        if ($deny = $this->denyReconcile($request)) {
            return $deny;
        }
        try {
            $link = $this->recon->suggestIndividual((int) $this->tenant->companyId(), $staged);
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['reconciliation' => $this->linkPayload($link)], status: 201);
    }

    public function allocateAggregate(Request $request): JsonResponse
    {
        if ($deny = $this->denyReconcile($request)) {
            return $deny;
        }
        $data = $request->validate([
            'manual_fastag_transaction_id' => ['required', 'integer'],
            'staged_transaction_ids' => ['required', 'array', 'min:1'],
            'staged_transaction_ids.*' => ['integer'],
        ]);
        try {
            $link = $this->recon->allocateToAggregate(
                (int) $this->tenant->companyId(),
                (int) $data['manual_fastag_transaction_id'],
                $data['staged_transaction_ids'],
                $request->user(),
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['reconciliation' => $this->linkPayload($link)], status: 201);
    }

    public function review(Request $request, int $reconciliation): JsonResponse
    {
        if ($deny = $this->denyReconcile($request)) {
            return $deny;
        }
        $data = $request->validate([
            'decision' => ['required', 'string', 'in:confirm,reject,needs_review'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        try {
            $link = $this->recon->review(
                (int) $this->tenant->companyId(),
                $reconciliation,
                $request->user(),
                $data['decision'],
                $data['notes'] ?? null,
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['reconciliation' => $this->linkPayload($link)]);
    }

    public function approve(Request $request, int $reconciliation): JsonResponse
    {
        if ($deny = $this->denyReconcile($request)) {
            return $deny;
        }
        $data = $request->validate([
            'create_journal' => ['nullable', 'boolean'],
        ]);
        try {
            $link = $this->recon->approve(
                (int) $this->tenant->companyId(),
                $reconciliation,
                $request->user(),
                $data,
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['reconciliation' => $this->linkPayload($link)]);
    }

    /** Actual toll deductions less toll refunds, per vehicle. Recharges are never counted. */
    public function vehicleTolls(Request $request): JsonResponse
    {
        if ($deny = $this->denyRead($request)) {
            return $deny;
        }
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'fastag_account_id' => ['nullable', 'integer'],
        ]);

        return ApiResponse::success(['vehicle_toll_report' => $this->wallet->vehicleTolls((int) $this->tenant->companyId(), $data)]);
    }

    public function balance(Request $request, int $fastagAccount): JsonResponse
    {
        if ($deny = $this->denyRead($request)) {
            return $deny;
        }
        try {
            $payload = $this->wallet->reconcile((int) $this->tenant->companyId(), $fastagAccount);
        } catch (\Throwable) {
            return ApiResponse::error('not_found', 'FASTag account not found.', 404);
        }

        return ApiResponse::success(['balance_reconciliation' => $payload]);
    }

    private function denyRead(Request $request): ?JsonResponse
    {
        if (! $this->access->canReadPhase4E($request->user(), 'fastag')) {
            return ApiResponse::error('forbidden', 'Permission required.', 403);
        }

        return null;
    }

    private function denyManage(Request $request): ?JsonResponse
    {
        if (! $this->access->canManagePhase4E($request->user(), 'fastag')) {
            return ApiResponse::error('forbidden', 'Manage permission required.', 403);
        }

        return null;
    }

    private function denyReconcile(Request $request): ?JsonResponse
    {
        if (! $this->access->canReconcileFastag($request->user())) {
            return ApiResponse::error('forbidden', 'Reconcile permission required.', 403);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function linkPayload(FastagReconciliationLink $link): array
    {
        return [
            'id' => $link->id,
            'uuid' => $link->uuid,
            'link_type' => $link->link_type,
            'match_status' => $link->match_status,
            'match_method' => $link->match_method,
            'manual_fastag_transaction_id' => $link->manual_fastag_transaction_id,
            'staged_transaction_id' => $link->staged_transaction_id,
            'manual_amount' => $link->manual_amount !== null ? Money::toApiString((string) $link->manual_amount) : null,
            'staged_total' => $link->staged_total !== null ? Money::toApiString((string) $link->staged_total) : null,
            'difference_amount' => $link->difference_amount !== null ? Money::toApiString((string) $link->difference_amount) : null,
            'expense_already_recognized' => $link->expense_already_recognized,
            'journal_created_on_approve' => $link->journal_created_on_approve,
            'approval_status' => $link->approval_status,
            'evidence' => $link->evidence,
        ];
    }

    private function asIso(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof CarbonInterface) {
            return $value->toIso8601String();
        }

        return (string) $value;
    }
}
