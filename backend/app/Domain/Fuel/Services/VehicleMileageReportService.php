<?php

namespace App\Domain\Fuel\Services;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fuel\Enums\MileageCalculationStatus;
use App\Domain\Fuel\Models\TripMileageSnapshot;
use App\Domain\Fuel\Models\VehicleMileageWarning;
use App\Domain\Shared\Support\Money;
use App\Domain\Trips\Models\Trip;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Weighted mileage reports: total eligible distance / total eligible consumption.
 * Never averages trip KM/L values. Never silently mixes actual and estimated.
 */
final class VehicleMileageReportService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function fleet(int $companyId, string $basis, array $filters = []): array
    {
        if (! in_array($basis, ['actual', 'estimated'], true)) {
            throw new InvalidArgumentException('Measurement basis is required. No default method is applied.');
        }
        $query = TripMileageSnapshot::query()
            ->where('company_id', $companyId)
            ->whereIn('id', function ($sub) use ($companyId): void {
                $sub->selectRaw('MAX(id)')
                    ->from('trip_mileage_snapshots')
                    ->where('company_id', $companyId)
                    ->groupBy('trip_id');
            });
        if (! empty($filters['from'])) {
            $query->whereDate('calculated_at', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('calculated_at', '<=', $filters['to']);
        }
        $rows = $query->get();
        $eligible = $basis === 'actual'
            ? $rows->filter(fn (TripMileageSnapshot $s) => ! $s->is_estimated
                && $s->calculation_status === MileageCalculationStatus::Complete->value
                && $s->fuel_consumed_known
                && $s->distance_km !== null
                && $s->fuel_consumed_litres !== null
                && bccomp((string) $s->fuel_consumed_litres, '0.000', 3) > 0)
            : $rows->filter(fn (TripMileageSnapshot $s) => $s->is_estimated
                && $s->calculation_status === MileageCalculationStatus::Estimated->value
                && $s->distance_km !== null
                && $s->fuel_purchased_litres !== null
                && bccomp((string) $s->fuel_purchased_litres, '0.000', 3) > 0);
        $covered = $eligible->pluck('vehicle_id')->unique();
        $vehicles = Vehicle::query()->where('company_id', $companyId)->pluck('id');
        $aggregate = $basis === 'actual' ? $this->weighted($eligible) : $this->weightedPurchased($eligible);

        return [
            'basis' => $basis,
            'actual_and_estimated_combined' => false,
            'measurement_method_default' => null,
            'aggregate' => $aggregate,
            'vehicles_total' => $vehicles->count(),
            'vehicles_with_eligible_snapshots' => $covered->count(),
            'vehicles_without_eligible_snapshots' => $vehicles->diff($covered)->count(),
            'excluded_other_basis_count' => $rows->count() - $eligible->count(),
            'cross_month_allocation_policy' => 'pending',
            'period_label' => 'completed_trip_period_summaries',
            'note' => 'Weighted distance divided by eligible fuel for the requested basis only. B-MILE-01 and B-MILE-02 remain open.',
        ];
    }

    public function vehicleReport(int $companyId, int $vehicleId, array $filters = []): array
    {
        $includeEstimated = (bool) ($filters['include_estimated'] ?? false);
        $q = TripMileageSnapshot::query()
            ->where('company_id', $companyId)
            ->where('vehicle_id', $vehicleId)
            ->whereIn('id', function ($sub) use ($companyId, $vehicleId) {
                $sub->selectRaw('MAX(id)')
                    ->from('trip_mileage_snapshots')
                    ->where('company_id', $companyId)
                    ->where('vehicle_id', $vehicleId)
                    ->groupBy('trip_id');
            });

        if (! empty($filters['from'])) {
            $q->whereDate('calculated_at', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $q->whereDate('calculated_at', '<=', $filters['to']);
        }

        $rows = $q->orderBy('id')->get();
        $actual = $rows->filter(fn (TripMileageSnapshot $s) => ! $s->is_estimated
            && $s->calculation_status === MileageCalculationStatus::Complete->value
            && $s->fuel_consumed_known
            && $s->distance_km !== null
            && $s->fuel_consumed_litres !== null
            && bccomp((string) $s->fuel_consumed_litres, '0.000', 3) > 0);

        $estimated = $rows->filter(fn (TripMileageSnapshot $s) => $s->is_estimated
            && $s->calculation_status === MileageCalculationStatus::Estimated->value);

        $actualAgg = $this->weighted($actual);
        $estimatedAgg = $includeEstimated ? $this->weightedPurchased($estimated) : null;

        return [
            'vehicle_id' => $vehicleId,
            'actual' => $actualAgg,
            'estimated' => $estimatedAgg,
            'actual_and_estimated_combined' => false,
            'note' => 'Weighted mileage = total eligible distance / total eligible fuel. Trip KM/L values are not averaged.',
            'cross_month_allocation_policy' => 'pending',
            'period_label' => 'completed_trip_period_summaries',
            'period_label_note' => 'Completed-trip-period summaries are separate from true calendar-period fuel consumption.',
            'trip_count_actual' => $actual->count(),
            'trip_count_estimated' => $estimated->count(),
            'warnings' => VehicleMileageWarning::query()
                ->where('company_id', $companyId)
                ->where('vehicle_id', $vehicleId)
                ->where('status', 'open')
                ->orderByDesc('id')
                ->limit(50)
                ->get()
                ->map(fn (VehicleMileageWarning $w) => [
                    'id' => $w->id,
                    'trip_id' => $w->trip_id,
                    'observed_km_per_litre' => $w->observed_km_per_litre !== null ? (string) $w->observed_km_per_litre : null,
                    'threshold_km_per_litre' => $w->threshold_km_per_litre !== null ? (string) $w->threshold_km_per_litre : null,
                    'from_verified_measurement' => $w->from_verified_measurement,
                ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function monthly(int $companyId, int $vehicleId, string $periodCode): array
    {
        [$y, $m] = array_map('intval', explode('-', $periodCode));
        $from = Carbon::create($y, $m, 1)->startOfMonth()->toDateString();
        $to = Carbon::create($y, $m, 1)->endOfMonth()->toDateString();

        return array_merge(
            $this->vehicleReport($companyId, $vehicleId, ['from' => $from, 'to' => $to]),
            ['period_code' => $periodCode, 'granularity' => 'monthly'],
        );
    }

    /**
     * The year's totals and each calendar month's actual mileage for the trend.
     *
     * @return array<string, mixed>
     */
    public function yearly(int $companyId, int $vehicleId, int $year): array
    {
        $months = [];
        for ($month = 1; $month <= 12; $month++) {
            $code = sprintf('%04d-%02d', $year, $month);
            $months[] = ['period_code' => $code, 'actual' => $this->monthly($companyId, $vehicleId, $code)['actual']];
        }

        return array_merge(
            $this->vehicleReport($companyId, $vehicleId, [
                'from' => sprintf('%04d-01-01', $year),
                'to' => sprintf('%04d-12-31', $year),
            ]),
            ['year' => $year, 'granularity' => 'yearly', 'months' => $months],
        );
    }

    /**
     * Driver-wise where driving assignments link trips.
     *
     * @return array<string, mixed>
     */
    public function driverReport(int $companyId, int $driverId, array $filters = []): array
    {
        $tripIds = Trip::query()
            ->where('company_id', $companyId)
            ->where('driver_id', $driverId)
            ->pluck('id');

        $snaps = TripMileageSnapshot::query()
            ->where('company_id', $companyId)
            ->whereIn('trip_id', $tripIds)
            ->whereIn('id', function ($sub) use ($companyId, $tripIds) {
                $sub->selectRaw('MAX(id)')
                    ->from('trip_mileage_snapshots')
                    ->where('company_id', $companyId)
                    ->whereIn('trip_id', $tripIds)
                    ->groupBy('trip_id');
            })
            ->get()
            ->filter(fn (TripMileageSnapshot $s) => ! $s->is_estimated
                && $s->calculation_status === MileageCalculationStatus::Complete->value
                && $s->fuel_consumed_known);

        return [
            'driver_id' => $driverId,
            'actual' => $this->weighted($snaps),
            'note' => 'Based on trips assigned to the driver. Estimated rows excluded.',
            'trip_count' => $snaps->count(),
        ];
    }

    /**
     * @param  iterable<TripMileageSnapshot>  $rows
     * @return array<string, mixed>
     */
    private function weighted(iterable $rows): array
    {
        $distance = '0.0';
        $fuel = '0.000';
        $purchasedAmount = '0.00';
        $count = 0;
        foreach ($rows as $s) {
            $distance = bcadd($distance, Money::normalizeQuantity((string) $s->distance_km, 1), 1);
            $fuel = bcadd($fuel, Money::normalizeQuantity((string) $s->fuel_consumed_litres, 3), 3);
            if ($s->fuel_purchased_amount !== null) {
                $purchasedAmount = Money::add($purchasedAmount, Money::toApiString((string) $s->fuel_purchased_amount));
            }
            $count++;
        }

        $kmpl = bccomp($fuel, '0.000', 3) > 0 ? Money::divide($distance, $fuel, 3) : null;
        $costPerKm = bccomp($distance, '0.0', 1) > 0 ? Money::divide($purchasedAmount, $distance, 4) : null;

        return [
            'total_distance_km' => Money::normalizeQuantity($distance, 1),
            'total_fuel_consumed_litres' => Money::normalizeQuantity($fuel, 3),
            'weighted_km_per_litre' => $kmpl,
            'purchased_cost_per_km_label' => 'purchased_fuel_cost_per_km',
            'purchased_cost_per_km' => $costPerKm,
            'snapshot_count' => $count,
        ];
    }

    /**
     * @param  iterable<TripMileageSnapshot>  $rows
     * @return array<string, mixed>
     */
    private function weightedPurchased(iterable $rows): array
    {
        $distance = '0.0';
        $fuel = '0.000';
        $count = 0;
        foreach ($rows as $s) {
            if ($s->distance_km === null || $s->fuel_purchased_litres === null) {
                continue;
            }
            if (bccomp((string) $s->fuel_purchased_litres, '0.000', 3) <= 0) {
                continue;
            }
            $distance = bcadd($distance, Money::normalizeQuantity((string) $s->distance_km, 1), 1);
            $fuel = bcadd($fuel, Money::normalizeQuantity((string) $s->fuel_purchased_litres, 3), 3);
            $count++;
        }

        return [
            'total_distance_km' => Money::normalizeQuantity($distance, 1),
            'total_fuel_purchased_litres' => Money::normalizeQuantity($fuel, 3),
            'weighted_estimated_km_per_litre' => bccomp($fuel, '0.000', 3) > 0 ? Money::divide($distance, $fuel, 3) : null,
            'is_estimated' => true,
            'snapshot_count' => $count,
        ];
    }
}
