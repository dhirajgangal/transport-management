<?php

namespace App\Domain\Trips\Services;

use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Fuel\Services\TripFuelMileageService;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Trips\Enums\AllocationScope;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripExpense;
use App\Domain\Trips\Models\TripLoad;

/**
 * Excel/report data contract for a parent round trip (ADR-034).
 * Final Excel export is deferred to the reporting phase — this builds the payload only.
 */
final class RoundTripReportBuilder
{
    public function __construct(
        private readonly TripContributionService $contribution,
        private readonly TripFuelMileageService $tripMileage,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Trip $trip): array
    {
        $contribution = $this->contribution->preview($trip);

        $freightMovements = [];
        $loads = TripLoad::query()
            ->where('trip_id', $trip->id)
            ->orderBy('sequence')
            ->get();

        foreach ($loads as $load) {
            $freightMovements[] = [
                'sequence' => $load->sequence,
                'origin' => $load->origin_name_snapshot,
                'destination' => $load->destination_name_snapshot,
                'party' => $load->party_name_snapshot,
                'material' => $load->material_name_snapshot,
                'estimated_weight' => $load->estimated_weight !== null ? (string) $load->estimated_weight : null,
                'freight_amount' => $load->freight_amount_is_set
                    ? Money::toApiString($load->freight_amount ?? '0')
                    : null,
                'freight_amount_is_set' => (bool) $load->freight_amount_is_set,
                'is_empty_travel' => (bool) $load->is_empty_travel,
                'payment_status' => EnumValue::toString($load->payment_status),
                'loading_date' => DateValue::toDateString($load->loading_date),
                'unloading_date' => DateValue::toDateString($load->unloading_date),
                'notes' => $load->notes,
            ];
        }

        $expenses = [];
        $expenseRows = TripExpense::query()->approved()
            ->where('trip_id', $trip->id)
            ->where(function ($q): void {
                $q->whereNull('allocation_scope')
                    ->orWhere('allocation_scope', AllocationScope::Trip->value);
            })
            ->orderBy('id')
            ->get();

        foreach ($expenseRows as $expense) {
            $expenses[] = [
                'id' => $expense->id,
                'expense_category_id' => $expense->expense_category_id,
                'trip_load_id' => $expense->trip_load_id,
                'amount' => Money::toApiString($expense->amount),
                'expense_name' => $expense->expense_name,
                'expense_description' => $expense->expense_description,
                'expense_date' => DateValue::toDateString($expense->expense_date),
                'notes' => $expense->notes,
                // Optional load reference is for traceability only — amount counted once at trip scope.
                'counted_once_in_trip_total' => true,
            ];
        }

        $diesel = [];
        $dieselRows = DieselEntry::query()
            ->where('trip_id', $trip->id)
            ->where(function ($q): void {
                $q->whereNull('allocation_scope')
                    ->orWhere('allocation_scope', AllocationScope::Trip->value);
            })
            ->orderBy('id')
            ->get();

        foreach ($dieselRows as $entry) {
            $diesel[] = [
                'id' => $entry->id,
                'amount' => Money::toApiString($entry->amount),
                'litres' => $entry->litres !== null ? (string) $entry->litres : null,
                'trip_load_id' => $entry->trip_load_id ?? null,
                'counted_once_in_trip_total' => true,
            ];
        }

        return [
            'report_type' => 'round_trip_grouped',
            'contract_version' => '1.1',
            'parent_trip' => [
                'id' => $trip->id,
                'trip_number' => $trip->trip_number,
                'vehicle_registration' => $trip->vehicle_registration_snapshot,
                'driver_name' => $trip->driver_name_snapshot,
                'status' => EnumValue::toString($trip->status),
                'planned_start_date' => DateValue::toDateString($trip->planned_start_date),
                'planned_end_date' => DateValue::toDateString($trip->planned_end_date),
                'started_at' => DateValue::toIso8601($trip->started_at),
                'completed_at' => DateValue::toIso8601($trip->completed_at),
                'origin' => $trip->origin_name_snapshot,
                'destination' => $trip->destination_name_snapshot,
            ],
            'freight_movements' => $freightMovements,
            'shared_expenses' => $expenses,
            'shared_diesel' => $diesel,
            'fuel_mileage' => $this->mileageSection($trip),
            'totals' => [
                'freight_entry_count' => $contribution['freight_entry_count'],
                'known_freight_subtotal' => $contribution['known_freight_subtotal'],
                'total_freight_amount' => $contribution['freight_amount'],
                'missing_freight_count' => $contribution['missing_freight_count'],
                'actual_expense_amount' => $contribution['actual_expense_amount'],
                'diesel_amount' => $contribution['diesel_amount'],
                'total_expense_amount' => $contribution['total_expense_amount'],
                'driver_advance_amount' => $contribution['driver_advance_amount'],
                'contribution_amount' => $contribution['contribution_amount'],
                'profitability_complete' => $contribution['profitability_complete'],
                'advance_excluded_from_contribution' => true,
                'shared_expenses_counted_once' => true,
            ],
            'excel_layout_notes' => [
                'one_row_per_freight_movement',
                'shared_expenses_and_diesel_appear_once_per_parent_trip',
                'do_not_multiply_shared_costs_by_load_count',
                'monthly_vehicle_report_may_contain_multiple_parent_trips',
                'aggregate_freight_and_expenses_from_parent_totals_not_row_copies',
                'fuel_mileage_is_parent_trip_once_not_per_load',
                'gps_distance_is_observational_only',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mileageSection(Trip $trip): array
    {
        $latest = $this->tripMileage->latestForTrip((int) $trip->company_id, (int) $trip->id);
        if ($latest !== null) {
            return [
                'snapshot_id' => $latest->id,
                'calculation_status' => $latest->calculation_status,
                'measurement_method' => $latest->measurement_method,
                'is_estimated' => $latest->is_estimated,
                'distance_km' => $latest->distance_km !== null ? (string) $latest->distance_km : null,
                'fuel_consumed_litres' => $latest->fuel_consumed_litres !== null ? (string) $latest->fuel_consumed_litres : null,
                'km_per_litre' => $latest->km_per_litre !== null ? (string) $latest->km_per_litre : null,
                'creates_expense_journal' => false,
                'odometer_authoritative' => true,
                'gps_distance_authoritative' => false,
            ];
        }

        $preview = $this->tripMileage->preview($trip);

        return [
            'snapshot_id' => null,
            'calculation_status' => $preview['calculation_status'] ?? 'unavailable',
            'measurement_method' => $preview['measurement_method'] ?? null,
            'is_estimated' => (bool) ($preview['is_estimated'] ?? false),
            'distance_km' => $preview['distance_km'] ?? null,
            'fuel_consumed_litres' => $preview['fuel_consumed_litres'] ?? null,
            'km_per_litre' => $preview['km_per_litre'] ?? null,
            'message' => $preview['message'] ?? null,
            'creates_expense_journal' => false,
            'odometer_authoritative' => true,
            'gps_distance_authoritative' => false,
        ];
    }
}
