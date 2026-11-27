<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Fleet\Models\ExpenseCategory;
use App\Domain\Shared\Services\IdempotencyService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Trips\Enums\TripStatus;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripExpense;
use App\Domain\Trips\Models\TripLoad;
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

        $paginator = $query->paginate(min(100, max(1, $request->integer('per_page', 20))));

        return ApiResponse::success([
            'trip_expenses' => TripExpenseResource::collection($paginator->items())->resolve(),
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

            $trip = Trip::query()->findOrFail($data['trip_id']);

            if ($this->access->isDriver($request->user())) {
                $this->policy->authorizeExpenseTrip($request->user(), $trip->id);
            }

            if ($trip->status === TripStatus::Cancelled) {
                return ApiResponse::error('validation_error', 'Cannot add expense to cancelled trip.', 422);
            }

            $category = ExpenseCategory::query()->findOrFail($data['expense_category_id']);
            if ($category->requires_custom_name && empty($data['expense_name'])) {
                return ApiResponse::error('validation_error', 'expense_name is required for this category.', 422);
            }
            if ($category->requires_description && empty($data['expense_description'])) {
                return ApiResponse::error('validation_error', 'expense_description is required for this category.', 422);
            }

            try {
                $amount = Money::normalize($data['amount']);
            } catch (InvalidArgumentException $e) {
                return ApiResponse::error('validation_error', $e->getMessage(), 422);
            }

            $tripLoadId = null;
            if (! empty($data['trip_load_id'])) {
                $load = TripLoad::query()
                    ->where('trip_id', $trip->id)
                    ->whereKey((int) $data['trip_load_id'])
                    ->firstOrFail();
                $tripLoadId = $load->id;
            }

            // Repeated same-category expenses are allowed; only client_uuid / idempotency prevent duplicates.
            // Optional trip_load_id is traceability only — contribution still counts the amount once (ADR-034).
            $expense = TripExpense::query()->create([
                'company_id' => $trip->company_id,
                'client_uuid' => $data['client_uuid'] ?? null,
                'trip_id' => $trip->id,
                'trip_load_id' => $tripLoadId,
                'allocation_scope' => 'trip',
                'expense_category_id' => $category->id,
                'amount' => $amount,
                'expense_name' => $data['expense_name'] ?? null,
                'expense_description' => $data['expense_description'] ?? null,
                'expense_date' => $data['expense_date'],
                'notes' => $data['notes'] ?? null,
                'receipt_attachment_id' => $data['receipt_attachment_id'] ?? null,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);

            $this->auditLogger->log('trip_expense.created', $request->user(), $expense->company_id, $expense);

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
        $data = $request->validate([
            'expense_category_id' => ['sometimes', 'integer'],
            'amount' => ['sometimes', 'string'],
            'expense_date' => ['sometimes', 'date'],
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
        $expense->updated_by = $request->user()->id;
        $expense->save();

        $this->auditLogger->log('trip_expense.updated', $request->user(), $expense->company_id, $expense);

        return ApiResponse::success([
            'trip_expense' => (new TripExpenseResource($expense))->resolve(),
        ]);
    }

    public function destroy(Request $request, int $tripExpense): JsonResponse
    {
        if (! $this->access->can($request->user(), 'expenses.manage')) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $expense = TripExpense::query()->findOrFail($tripExpense);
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
