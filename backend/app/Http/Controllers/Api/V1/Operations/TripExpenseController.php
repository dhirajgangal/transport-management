<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Fleet\Models\ExpenseCategory;
use App\Domain\Shared\Exceptions\DomainConflictException;
use App\Domain\Shared\Services\IdempotencyService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripExpense;
use App\Domain\Trips\Services\DriverAdvanceSettlementService;
use App\Domain\Trips\Services\TripExpenseEntryService;
use App\Http\Controllers\Api\V1\Operations\Concerns\PaginatesOperations;
use App\Http\Controllers\Controller;
use App\Http\Resources\Operations\TripExpenseResource;
use App\Policies\DriverEntryPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class TripExpenseController extends Controller
{
    use PaginatesOperations;

    public function __construct(
        private readonly DriverEntryPolicy $policy,
        private readonly OperationalAccess $access,
        private readonly IdempotencyService $idempotency,
        private readonly AuditLogger $auditLogger,
        private readonly DriverAdvanceSettlementService $settlements,
        private readonly TripExpenseEntryService $entries,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $this->access->canManageExpenses($request->user()) && ! $this->access->canReadTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $query = TripExpense::query()->orderByDesc('id');

        if ($this->access->isDriver($request->user())) {
            $driverId = $this->access->driverProfileId($request->user());
            $query = TripExpense::visibleToDriver($request->user(), $driverId)->orderByDesc('id');
        }

        if ($request->filled('trip_id')) {
            $query->where('trip_id', $request->integer('trip_id'));
        }

        // Totals cover everything the caller may see (and the trip, if given), not just this page or status.
        $sums = (clone $query)->reorder()->selectRaw('approval_status, SUM(amount) as total')
            ->groupBy('approval_status')->toBase()->pluck('total', 'approval_status');
        $totals = [];
        foreach (['pending', 'approved', 'rejected'] as $status) {
            $totals[$status.'_amount'] = Money::toApiString((string) ($sums[$status] ?? '0'));
        }

        if ($request->filled('approval_status')) {
            $query->where('approval_status', $request->string('approval_status')->toString());
        }

        $paginator = $query->with('trip:id,trip_number')->paginate(min(100, max(1, $request->integer('per_page', 20))));

        return ApiResponse::success([
            'trip_expenses' => TripExpenseResource::collection($paginator->items())->resolve(),
            'totals' => $totals,
        ], $this->paginationMeta($paginator));
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->access->canManageExpenses($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        return DB::transaction(fn () => $this->idempotency->handle($request, $request->user(), function () use ($request) {
            $data = $request->validate([
                'client_uuid' => ['nullable', 'uuid'],
                'trip_id' => ['required', 'integer'],
                'trip_load_id' => ['nullable', 'integer'],
                'expense_category_id' => ['required', 'integer'],
                'amount' => ['required', 'string'],
                'expense_name' => ['nullable', 'string', 'max:160'],
                'expense_description' => ['nullable', 'string', 'max:500'],
                'expense_date' => ['required', 'date'],
                'notes' => ['nullable', 'string', 'max:500'],
                'receipt_attachment_id' => ['nullable', 'integer'],
            ]);

            try {
                $expense = $this->entries->create($data, $request->user());
            } catch (DomainConflictException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status());
            }

            return ApiResponse::success([
                'trip_expense' => (new TripExpenseResource($expense))->resolve(),
            ], status: 201);
        }, function (array $body) use ($request): void {
            if ($this->access->isDriver($request->user()) && isset($body['data']['trip_expense'])) {
                $driverId = $this->access->driverProfileId($request->user());
                $entry = TripExpense::visibleToDriver($request->user(), $driverId)->whereKey($body['data']['trip_expense']['id'])->first();
                abort_unless($entry !== null, 403);
                $this->policy->authorizeExpenseTrip($request->user(), $entry->trip_id);
            }
        }));
    }

    public function show(Request $request, int $tripExpense): JsonResponse
    {
        $expense = TripExpense::query()->findOrFail($tripExpense);
        if ($deny = $this->denyDriverForeignExpense($request, $expense)) {
            return $deny;
        }

        if (! $this->access->canManageExpenses($request->user()) && ! $this->access->canReadTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        return ApiResponse::success([
            'trip_expense' => (new TripExpenseResource($expense))->resolve(),
        ]);
    }

    public function update(Request $request, int $tripExpense): JsonResponse
    {
        if (! $this->access->canManageExpenses($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        return DB::transaction(fn () => $this->updateExpense($request, $tripExpense));
    }

    private function updateExpense(Request $request, int $tripExpense): JsonResponse
    {
        $expense = TripExpense::query()->lockForUpdate()->findOrFail($tripExpense);
        if ($deny = $this->denyDriverForeignExpense($request, $expense)) {
            return $deny;
        }
        if ($this->access->isDriver($request->user())) {
            $this->policy->authorizeExpenseTrip($request->user(), $expense->trip_id);
        }
        if ($expense->isLocked()) {
            return ApiResponse::error('expense_locked', 'A posted or settled expense cannot be changed.', 422);
        }
        if ($this->access->isDriver($request->user()) && $expense->approval_status !== TripExpense::PENDING) {
            return ApiResponse::error('expense_decided', 'The office has already decided this expense.', 422);
        }
        $data = $request->validate([
            'expense_category_id' => ['sometimes', 'integer'],
            'amount' => ['sometimes', 'string'],
            'expense_date' => ['sometimes', 'date'],
            'expense_name' => ['nullable', 'string', 'max:160'],
            'expense_description' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
            'receipt_attachment_id' => ['nullable', 'integer'],
            'correction_reason' => ['nullable', 'string', 'max:500'],
        ]);

        if (isset($data['amount'])) {
            try {
                $data['amount'] = Money::normalize($data['amount']);
            } catch (InvalidArgumentException $e) {
                return ApiResponse::error('validation_error', $e->getMessage(), 422);
            }
        }

        if (! empty($data['correction_reason'])) {
            $expense->last_correction_reason = $data['correction_reason'];
            unset($data['correction_reason']);
        }

        $expense->fill($data);
        if (isset($data['expense_category_id'])) {
            $category = ExpenseCategory::query()->findOrFail($data['expense_category_id']);
            if ($category->requires_custom_name && ! $expense->expense_name) {
                return ApiResponse::error('validation_error', 'expense_name is required for this category.', 422);
            }
            if ($category->requires_description && ! $expense->expense_description) {
                return ApiResponse::error('validation_error', 'expense_description is required for this category.', 422);
            }
        }
        $expense->updated_by = $request->user()->id;
        $expense->save();

        $this->auditLogger->log('trip_expense.updated', $request->user(), $expense->company_id, $expense);

        return ApiResponse::success([
            'trip_expense' => (new TripExpenseResource($expense))->resolve(),
        ]);
    }

    public function approve(Request $request, int $tripExpense): JsonResponse
    {
        return $this->decide($request, $tripExpense, TripExpense::APPROVED, null);
    }

    public function reject(Request $request, int $tripExpense): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return $this->decide($request, $tripExpense, TripExpense::REJECTED, $data['reason']);
    }

    /** A decision is final: repeating it changes nothing, and the opposite one is refused. */
    private function decide(Request $request, int $id, string $status, ?string $reason): JsonResponse
    {
        if (! $this->access->can($request->user(), 'expenses.manage')) {
            return ApiResponse::error('forbidden', 'Not allowed to decide expenses.', 403);
        }

        return DB::transaction(function () use ($request, $id, $status, $reason): JsonResponse {
            $expense = TripExpense::query()->lockForUpdate()->findOrFail($id);
            if ($expense->approval_status !== $status) {
                if ($expense->approval_status !== TripExpense::PENDING) {
                    return ApiResponse::error('expense_decided', 'This expense has already been decided.', 409);
                }
                if ($this->settlements->isPosted($expense->trip_id)) {
                    return ApiResponse::error('settlement_posted', 'The advance settlement of this trip is already posted.', 422);
                }
                $expense->forceFill([
                    'approval_status' => $status,
                    'approved_by' => $request->user()->id,
                    'approved_at' => now(),
                    'rejection_reason' => $reason,
                    'updated_by' => $request->user()->id,
                ])->save();
                $this->auditLogger->log('trip_expense.'.$status, $request->user(), $expense->company_id, $expense);
            }

            return ApiResponse::success(['trip_expense' => (new TripExpenseResource($expense))->resolve()]);
        });
    }

    public function destroy(Request $request, int $tripExpense): JsonResponse
    {
        if (! $this->access->can($request->user(), 'expenses.manage')) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $expense = TripExpense::query()->findOrFail($tripExpense);
        if ($expense->isLocked()) {
            return ApiResponse::error('expense_locked', 'A posted or settled expense cannot be removed.', 422);
        }
        $expense->delete();
        $this->auditLogger->log('trip_expense.archived', $request->user(), $expense->company_id, $expense);

        return ApiResponse::success(['archived' => true]);
    }

    private function denyDriverForeignExpense(Request $request, TripExpense $expense): ?JsonResponse
    {
        if (! $this->access->isDriver($request->user())) {
            return null;
        }

        $driverId = $this->access->driverProfileId($request->user());
        if (! TripExpense::visibleToDriver($request->user(), $driverId)->whereKey($expense->id)->exists()) {
            return ApiResponse::error('forbidden', 'Trip not assigned to you.', 403);
        }

        return null;
    }
}
