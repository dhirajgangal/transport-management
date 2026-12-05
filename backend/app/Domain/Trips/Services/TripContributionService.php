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
 * Operational contribution preview — no journals (Phase 3.1B).
 * Parent round trip: Σ applicable load freights − shared diesel − actual trip expenses (ADR-034).
 * Advances (સિલક) are excluded from expense deduction (ADR-031).
 */
final class TripContributionService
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
                // Empty travel earns no freight — never invent income.
                continue;
            }
            if ($load->freight_amount_is_set) {
                $knownFreight = Money::add($knownFreight, Money::toApiString($load->freight_amount ?? '0'));
            } else {
                $missingFreightCount++;
            }
        }

        // Compatibility: if no loads yet, fall back to trip freight snapshot.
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

        // Actual trip expenses only — optional trip_load_id is traceability; amount counted once.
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
        $contribution = Money::subtract($knownFreight, $totalExpense);
        $profitabilityComplete = $missingFreightCount === 0;

        $trip->contribution_amount = $contribution;
        $trip->save();

        return [
            'trip_id' => $trip->id,
            'load_count' => $loads->count(),
            'freight_entry_count' => $loads->where('is_empty_travel', false)->count(),
            'known_freight_subtotal' => $knownFreight,
            'freight_amount' => $knownFreight,
            'missing_freight_count' => $missingFreightCount,
            'diesel_amount' => $dieselAmount,
            'actual_expense_amount' => $expenseAmount,
            'total_expense_amount' => $totalExpense,
            'driver_advance_amount' => $advanceAmount,
            'contribution_amount' => $contribution,
            'profitability_complete' => $profitabilityComplete,
            'advance_excluded_from_contribution' => true,
            'shared_expenses_counted_once' => true,
            'formula' => 'sum(applicable_load_freight) - shared_trip_diesel - actual_trip_expenses (advances excluded; empty travel = 0)',
        ];
    }
}
