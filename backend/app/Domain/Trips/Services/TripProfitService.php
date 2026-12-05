<?php

namespace App\Domain\Trips\Services;

use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Shared\Support\Money;
use App\Domain\Trips\Enums\AllocationScope;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripAdvance;
use App\Domain\Trips\Models\TripExpense;
use App\Domain\Trips\Models\TripLoad;

/**
 * Operational trip profit preview only — no partner distribution.
 * Formula: Σ applicable load freight − trip diesel − actual trip expenses (ADR-034).
 * Driver advances (સિલક) are excluded (ADR-031).
 */
final class TripProfitService
{
    /**
     * @return array<string, mixed>
     */
    public function preview(Trip $trip): array
    {
        $loads = TripLoad::query()->where('trip_id', $trip->id)->get();

        $knownFreight = '0.00';
        $missingFreightCount = 0;
        foreach ($loads as $load) {
            if ($load->is_empty_travel) {
                continue;
            }
            if ($load->freight_amount_is_set) {
                $knownFreight = Money::add($knownFreight, Money::toApiString($load->freight_amount ?? '0'));
            } else {
                $missingFreightCount++;
            }
        }

        if ($loads->isEmpty()) {
            $knownFreight = Money::toApiString($trip->freight_amount ?? '0');
        }

        $diesel = DieselEntry::query()
            ->where('trip_id', $trip->id)
            ->where(function ($q): void {
                $q->whereNull('allocation_scope')
                    ->orWhere('allocation_scope', AllocationScope::Trip->value);
            })
            ->sum('amount');

        $expenses = TripExpense::query()->approved()
            ->where('trip_id', $trip->id)
            ->where(function ($q): void {
                $q->whereNull('allocation_scope')
                    ->orWhere('allocation_scope', AllocationScope::Trip->value);
            })
            ->sum('amount');

        $advances = TripAdvance::query()->where('trip_id', $trip->id)->sum('amount');

        $dieselAmount = Money::toApiString($diesel);
        $expenseAmount = Money::toApiString($expenses);
        $advanceAmount = Money::toApiString($advances);
        $totalExpense = Money::add($dieselAmount, $expenseAmount);
        $profit = Money::subtract($knownFreight, $totalExpense);

        return [
            'trip_id' => $trip->id,
            'freight_amount' => $knownFreight,
            'known_freight_subtotal' => $knownFreight,
            'missing_freight_count' => $missingFreightCount,
            'diesel_amount' => $dieselAmount,
            'expense_amount' => $expenseAmount,
            'total_expense_amount' => $totalExpense,
            'driver_advance_amount' => $advanceAmount,
            'profit_amount' => $profit,
            'profitability_complete' => $missingFreightCount === 0,
            'formula' => 'sum(applicable_load_freight) - trip_diesel - actual_trip_expenses (driver advances excluded)',
        ];
    }
}
