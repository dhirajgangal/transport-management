<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripExpense;
use App\Http\Controllers\Api\V1\Operations\Concerns\PaginatesOperations;
use App\Http\Controllers\Controller;
use App\Http\Resources\Operations\DieselEntryResource;
use App\Http\Resources\Operations\TripExpenseResource;
use App\Http\Resources\Operations\TripResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Driver-scoped convenience endpoints (same authorization as own-resource filters).
 */
class DriverOperationsController extends Controller
{
    use PaginatesOperations;

    public function __construct(private readonly OperationalAccess $access) {}

    public function trips(Request $request): JsonResponse
    {
        if (! $this->access->isDriver($request->user()) || ! $this->access->can($request->user(), 'trips.read.own')) {
            return ApiResponse::error('forbidden', 'Driver access only.', 403);
        }

        $driverId = $this->access->driverProfileId($request->user());
        $paginator = Trip::query()
            ->whereNotNull('driver_id')->where('driver_id', $driverId)
            ->orderByDesc('id')
            ->paginate(min(100, max(1, $request->integer('per_page', 20))));

        return ApiResponse::success([
            'trips' => TripResource::collection($paginator->items())->resolve(),
        ], $this->paginationMeta($paginator));
    }

    public function dieselEntries(Request $request): JsonResponse
    {
        if (! $this->access->isDriver($request->user()) || ! $this->access->can($request->user(), 'diesel.manage.own')) {
            return ApiResponse::error('forbidden', 'Driver access only.', 403);
        }

        $driverId = $this->access->driverProfileId($request->user());
        $paginator = DieselEntry::visibleToDriver($driverId)
            ->with(['trip:id,trip_number', 'payable'])
            ->orderByDesc('id')
            ->paginate(min(100, max(1, $request->integer('per_page', 20))));

        return ApiResponse::success([
            'diesel_entries' => DieselEntryResource::collection($paginator->items())->resolve(),
        ], $this->paginationMeta($paginator));
    }

    public function tripExpenses(Request $request): JsonResponse
    {
        if (! $this->access->isDriver($request->user()) || ! $this->access->can($request->user(), 'expenses.manage.own')) {
            return ApiResponse::error('forbidden', 'Driver access only.', 403);
        }

        $driverId = $this->access->driverProfileId($request->user());
        $paginator = TripExpense::visibleToDriver($request->user(), $driverId)
            ->with('trip:id,trip_number')
            ->orderByDesc('id')
            ->paginate(min(100, max(1, $request->integer('per_page', 20))));

        return ApiResponse::success([
            'trip_expenses' => TripExpenseResource::collection($paginator->items())->resolve(),
        ], $this->paginationMeta($paginator));
    }
}
