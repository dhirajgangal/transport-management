<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Trips\Enums\TripStatus;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripExpense;
use App\Http\Controllers\Controller;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private readonly OperationalAccess $access) {}

    public function operations(Request $request): JsonResponse
    {
        if (! $this->access->canReadTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $tripQuery = Trip::query();
        $dieselQuery = DieselEntry::query();
        $expenseQuery = TripExpense::query();

        if ($this->access->isDriver($request->user())) {
            $driverId = $this->access->driverProfileId($request->user());
            $tripQuery->whereNotNull('driver_id')->where('driver_id', $driverId);
            $dieselQuery = DieselEntry::visibleToDriver($driverId);
            $expenseQuery = TripExpense::visibleToDriver($request->user(), $driverId);
        }

        $byStatus = [];
        foreach (TripStatus::cases() as $status) {
            $byStatus[$status->value] = (clone $tripQuery)->where('status', $status->value)->count();
        }

        $payload = [
            'trips_by_status' => $byStatus,
            'active_trips' => (clone $tripQuery)->whereIn('status', [
                TripStatus::Assigned->value,
                TripStatus::InProgress->value,
            ])->count(),
            'diesel_entries_today' => (clone $dieselQuery)
                ->whereDate('filled_on', BusinessDate::today())
                ->count(),
            'trip_expenses_today' => (clone $expenseQuery)
                ->whereDate('expense_date', BusinessDate::today())
                ->count(),
        ];

        if ($this->access->canReadCommercial($request->user())) {
            $payload['freight_in_progress'] = Money::toApiString(
                (clone $tripQuery)->whereIn('status', [
                    TripStatus::Assigned->value,
                    TripStatus::InProgress->value,
                    TripStatus::Completed->value,
                ])->sum('freight_amount'),
            );
        }

        if ($this->access->canReadProfit($request->user())) {
            $payload['diesel_amount_mtd'] = Money::toApiString(
                (clone $dieselQuery)->whereBetween('filled_on', [BusinessDate::monthStart(), BusinessDate::monthEnd()])
                    ->sum('amount'),
            );
        }

        return ApiResponse::success(['operations' => $payload]);
    }
}
