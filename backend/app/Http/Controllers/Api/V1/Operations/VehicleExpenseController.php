<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehicleExpense;
use App\Domain\Shared\Services\IdempotencyService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Http\Controllers\Api\V1\Operations\Concerns\PaginatesOperations;
use App\Http\Controllers\Controller;
use App\Http\Resources\Operations\VehicleExpenseResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class VehicleExpenseController extends Controller
{
    use PaginatesOperations;

    public function __construct(
        private readonly OperationalAccess $access,
        private readonly IdempotencyService $idempotency,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $this->access->can($request->user(), 'expenses.manage') && ! $this->access->canReadTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        if ($this->access->isDriver($request->user())) {
            return ApiResponse::error('forbidden', 'Drivers cannot list vehicle expenses.', 403);
        }

        $query = VehicleExpense::query()->orderByDesc('id');
        if ($request->filled('vehicle_id')) {
            $query->where('vehicle_id', $request->integer('vehicle_id'));
        }

        $paginator = $query->paginate(min(100, max(1, $request->integer('per_page', 20))));

        return ApiResponse::success([
            'vehicle_expenses' => VehicleExpenseResource::collection($paginator->items())->resolve(),
        ], $this->paginationMeta($paginator));
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->access->can($request->user(), 'expenses.manage')) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        return $this->idempotency->handle($request, $request->user(), function () use ($request) {
            $data = $request->validate([
                'client_uuid' => ['nullable', 'uuid'],
                'vehicle_id' => ['required', 'integer'],
                'expense_category_id' => ['required', 'integer'],
                'amount' => ['required', 'string'],
                'expense_date' => ['required', 'date'],
                'notes' => ['nullable', 'string', 'max:500'],
                'receipt_attachment_id' => ['nullable', 'integer'],
            ]);

            $vehicle = Vehicle::query()->findOrFail($data['vehicle_id']);

            try {
                $amount = Money::normalize($data['amount']);
            } catch (InvalidArgumentException $e) {
                return ApiResponse::error('validation_error', $e->getMessage(), 422);
            }

            $expense = VehicleExpense::query()->create([
                'company_id' => $vehicle->company_id,
                'client_uuid' => $data['client_uuid'] ?? null,
                'vehicle_id' => $vehicle->id,
                'expense_category_id' => $data['expense_category_id'],
                'amount' => $amount,
                'expense_date' => $data['expense_date'],
                'notes' => $data['notes'] ?? null,
                'receipt_attachment_id' => $data['receipt_attachment_id'] ?? null,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);

            $this->auditLogger->log('vehicle_expense.created', $request->user(), $expense->company_id, $expense);

            return ApiResponse::success([
                'vehicle_expense' => (new VehicleExpenseResource($expense))->resolve(),
            ], status: 201);
        });
    }

    public function show(Request $request, int $vehicleExpense): JsonResponse
    {
        if (! $this->access->can($request->user(), 'expenses.manage')) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $expense = VehicleExpense::query()->findOrFail($vehicleExpense);

        return ApiResponse::success([
            'vehicle_expense' => (new VehicleExpenseResource($expense))->resolve(),
        ]);
    }

    public function update(Request $request, int $vehicleExpense): JsonResponse
    {
        if (! $this->access->can($request->user(), 'expenses.manage')) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $expense = VehicleExpense::query()->findOrFail($vehicleExpense);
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

        return ApiResponse::success([
            'vehicle_expense' => (new VehicleExpenseResource($expense))->resolve(),
        ]);
    }

    public function destroy(Request $request, int $vehicleExpense): JsonResponse
    {
        if (! $this->access->can($request->user(), 'expenses.manage')) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $expense = VehicleExpense::query()->findOrFail($vehicleExpense);
        $expense->delete();

        return ApiResponse::success(['archived' => true]);
    }
}
