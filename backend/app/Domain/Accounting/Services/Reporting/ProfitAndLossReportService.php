<?php

namespace App\Domain\Accounting\Services\Reporting;

use App\Domain\Accounting\Enums\AccountClassification;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehicleGroup;
use App\Domain\Fleet\Models\VehicleGroupMember;
use App\Domain\Shared\Support\Money;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripLoad;
use App\Domain\Trips\Services\RoundTripReportBuilder;
use Carbon\CarbonImmutable;

/**
 * Vehicle / group / company P&amp;L from posted journals + operational contribution context.
 */
final class ProfitAndLossReportService
{
    public function __construct(
        private readonly JournalLedgerQuery $ledger,
        private readonly RoundTripReportBuilder $roundTrips,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function monthlyVehicle(int $companyId, int $vehicleId, string $periodCode): array
    {
        [$from, $to] = $this->periodBounds($periodCode);
        $vehicle = Vehicle::query()->where('company_id', $companyId)->whereKey($vehicleId)->firstOrFail();

        $expenseMap = $this->expenseBreakdown($companyId, $from, $to, $vehicleId);
        $revenueMap = $this->revenueBreakdown($companyId, $from, $to, $vehicleId);

        $recognizedRevenue = $revenueMap['total'];
        $recognizedExpenses = $expenseMap['total'];
        $accountingProfit = Money::subtract($recognizedRevenue, $recognizedExpenses);

        $ops = $this->operationalContribution($companyId, $vehicleId, $from, $to);

        return [
            'report_type' => 'monthly_vehicle_profit',
            'status' => 'draft',
            'period_code' => $periodCode,
            'from_date' => $from,
            'to_date' => $to,
            'vehicle' => [
                'id' => $vehicle->id,
                'registration_number' => $vehicle->registration_number,
            ],
            'revenue' => $revenueMap,
            'trip_expenses' => $expenseMap['trip_expenses'],
            'driver_expenses' => $expenseMap['driver_expenses'],
            'vehicle_expenses' => $expenseMap['vehicle_expenses'],
            'financial_summary' => [
                'total_recognized_income' => $recognizedRevenue,
                'total_recognized_expenses' => $recognizedExpenses,
                'accounting_profit_or_loss' => $accountingProfit,
                'cash_flow_note' => 'See cash-flow report; loan principal and FASTag recharge are not operating expenses.',
                'pending_recognition_amounts' => $ops['pending_freight'],
                'unclassified_transactions' => $expenseMap['unclassified'],
                'financial_readiness_incomplete' => $ops['missing_freight_count'] > 0,
            ],
            'operational_contribution' => $ops,
            'exclusions' => [
                'driver_advances_not_expense' => true,
                'capital_movements_excluded' => true,
                'loan_principal_excluded' => true,
                'fastag_recharge_excluded' => true,
            ],
            'measures_distinguished' => [
                'accounting_profit',
                'operational_trip_contribution',
                'workbook_distributable_basis_separate',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function monthlyGroup(int $companyId, int $vehicleGroupId, string $periodCode): array
    {
        [$from, $to] = $this->periodBounds($periodCode);
        $group = VehicleGroup::query()->where('company_id', $companyId)->whereKey($vehicleGroupId)->firstOrFail();
        $memberIds = $this->memberVehicleIds($companyId, $vehicleGroupId, $from, $to);

        $vehicles = [];
        $sumRevenue = '0.00';
        $sumExpense = '0.00';
        $sumProfit = '0.00';
        $midMonthFlags = [];

        foreach ($memberIds as $vehicleId) {
            $row = $this->monthlyVehicle($companyId, $vehicleId, $periodCode);
            $vehicles[] = [
                'vehicle_id' => $vehicleId,
                'registration_number' => $row['vehicle']['registration_number'],
                'accounting_profit_or_loss' => $row['financial_summary']['accounting_profit_or_loss'],
                'total_recognized_income' => $row['financial_summary']['total_recognized_income'],
                'total_recognized_expenses' => $row['financial_summary']['total_recognized_expenses'],
            ];
            $sumRevenue = Money::add($sumRevenue, $row['financial_summary']['total_recognized_income']);
            $sumExpense = Money::add($sumExpense, $row['financial_summary']['total_recognized_expenses']);
            $sumProfit = Money::add($sumProfit, $row['financial_summary']['accounting_profit_or_loss']);
        }

        $memberships = VehicleGroupMember::query()
            ->where('company_id', $companyId)
            ->where('vehicle_group_id', $vehicleGroupId)
            ->where(function ($q) use ($from, $to): void {
                $q->whereDate('effective_from', '<=', $to)
                    ->where(function ($qq) use ($from): void {
                        $qq->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from);
                    });
            })
            ->get();

        foreach ($memberships as $m) {
            $ef = (string) $m->effective_from;
            $et = $m->effective_to !== null ? (string) $m->effective_to : null;
            if ($ef > $from || ($et !== null && $et < $to)) {
                $midMonthFlags[] = [
                    'vehicle_id' => (int) $m->vehicle_id,
                    'code' => 'mid_month_group_membership',
                    'severity' => 'warning',
                    'message' => 'Group membership does not cover the full reporting month; allocation policy unresolved.',
                ];
            }
        }

        return [
            'report_type' => 'monthly_group_profit',
            'status' => 'draft',
            'period_code' => $periodCode,
            'vehicle_group' => [
                'id' => $group->id,
                'name' => $group->name,
            ],
            'member_vehicle_ids' => $memberIds,
            'vehicles' => $vehicles,
            'totals' => [
                'total_recognized_income' => $sumRevenue,
                'total_recognized_expenses' => $sumExpense,
                'accounting_profit_or_loss' => $sumProfit,
                'vehicle_count' => count($memberIds),
                'no_double_count_within_group' => true,
            ],
            'flags' => $midMonthFlags,
            'unallocated_group_expenses' => '0.00',
            'shared_expense_allocation' => 'not_auto_allocated',
        ];
    }

    /**
     * Company P&amp;L: vehicle results + unallocated company lines. Group rows are informational only.
     *
     * @return array<string, mixed>
     */
    public function monthlyCompany(int $companyId, string $periodCode): array
    {
        [$from, $to] = $this->periodBounds($periodCode);
        $vehicleIds = Vehicle::query()->where('company_id', $companyId)->orderBy('id')->pluck('id')->all();

        $vehicleRows = [];
        $sumVehicleProfit = '0.00';
        $sumVehicleRevenue = '0.00';
        $sumVehicleExpense = '0.00';

        foreach ($vehicleIds as $vehicleId) {
            $row = $this->monthlyVehicle($companyId, (int) $vehicleId, $periodCode);
            $vehicleRows[] = [
                'vehicle_id' => (int) $vehicleId,
                'registration_number' => $row['vehicle']['registration_number'],
                'accounting_profit_or_loss' => $row['financial_summary']['accounting_profit_or_loss'],
            ];
            $sumVehicleProfit = Money::add($sumVehicleProfit, $row['financial_summary']['accounting_profit_or_loss']);
            $sumVehicleRevenue = Money::add($sumVehicleRevenue, $row['financial_summary']['total_recognized_income']);
            $sumVehicleExpense = Money::add($sumVehicleExpense, $row['financial_summary']['total_recognized_expenses']);
        }

        $unallocated = $this->companyUnallocated($companyId, $from, $to);
        $companyProfit = Money::add($sumVehicleProfit, $unallocated['accounting_profit_or_loss']);

        $allIncome = $this->sumClassification($companyId, $from, $to, AccountClassification::Income);
        $allExpense = $this->sumClassification($companyId, $from, $to, AccountClassification::Expense);
        $postedCompanyProfit = Money::subtract($allIncome, $allExpense);

        return [
            'report_type' => 'monthly_company_profit',
            'status' => 'draft',
            'period_code' => $periodCode,
            'from_date' => $from,
            'to_date' => $to,
            'vehicles' => $vehicleRows,
            'vehicle_totals' => [
                'recognized_income' => $sumVehicleRevenue,
                'recognized_expenses' => $sumVehicleExpense,
                'accounting_profit_or_loss' => $sumVehicleProfit,
            ],
            'unallocated_company' => $unallocated,
            'consolidated' => [
                'vehicle_plus_unallocated_profit' => $companyProfit,
                'posted_income' => $allIncome,
                'posted_expenses' => $allExpense,
                'posted_accounting_profit_or_loss' => $postedCompanyProfit,
                'reconciles' => Money::compare($companyProfit, $postedCompanyProfit) === 0,
            ],
            'group_results_note' => 'Group reports are views over member vehicles; company totals use each vehicle once plus unallocated lines.',
            'double_count_prevention' => true,
        ];
    }

    /**
     * @return array{0:string,1:string}
     */
    public function periodBounds(string $periodCode): array
    {
        $start = CarbonImmutable::createFromFormat('Y-m', $periodCode)->startOfMonth();

        return [$start->toDateString(), $start->endOfMonth()->toDateString()];
    }

    /**
     * @return list<int>
     */
    private function memberVehicleIds(int $companyId, int $groupId, string $from, string $to): array
    {
        return VehicleGroupMember::query()
            ->where('company_id', $companyId)
            ->where('vehicle_group_id', $groupId)
            ->where(function ($q) use ($from, $to): void {
                $q->whereDate('effective_from', '<=', $to)
                    ->where(function ($qq) use ($from): void {
                        $qq->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from);
                    });
            })
            ->orderBy('vehicle_id')
            ->pluck('vehicle_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function revenueBreakdown(int $companyId, string $from, string $to, ?int $vehicleId): array
    {
        $freight = $this->ledger->accountNetMovement($companyId, '4000', $from, $to, $vehicleId);
        $other = $this->ledger->accountNetMovement($companyId, '4100', $from, $to, $vehicleId);

        return [
            'recognized_freight' => $freight,
            'other_operating_income' => $other,
            'total' => Money::add($freight, $other),
            'unrecognized_freight_shown_separately' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function expenseBreakdown(int $companyId, string $from, string $to, ?int $vehicleId): array
    {
        $codes = [
            'diesel' => '5000',
            'loading_labour' => '5010',
            'unloading_labour' => '5020',
            'toll' => '5030',
            'parking' => '5040',
            'entry_fee' => '5050',
            'gate_pass_fee' => '5060',
            'weighbridge' => '5070',
            'driver_salary' => '5100',
            'driver_allowance' => '5110',
            'daily_rate_wages' => '5120',
            'maintenance' => '5200',
            'insurance' => '5210',
            'loan_interest' => '5300',
            'cash_credit_interest' => '5310',
            'trip_operating' => '5400',
            'other_operating' => '5900',
        ];

        $amounts = [];
        foreach ($codes as $key => $code) {
            $amounts[$key] = $this->ledger->accountNetMovement($companyId, $code, $from, $to, $vehicleId);
        }
        // Interest reduces distributable result once (term loan + approved CC interest).
        $amounts['loan_interest'] = Money::add($amounts['loan_interest'], $amounts['cash_credit_interest']);

        $trip = Money::add(
            Money::add($amounts['diesel'], $amounts['loading_labour']),
            Money::add(
                Money::add($amounts['unloading_labour'], $amounts['entry_fee']),
                Money::add(
                    Money::add($amounts['gate_pass_fee'], $amounts['weighbridge']),
                    Money::add($amounts['toll'], Money::add($amounts['parking'], $amounts['trip_operating'])),
                ),
            ),
        );

        $driver = Money::add($amounts['driver_salary'], Money::add($amounts['driver_allowance'], $amounts['daily_rate_wages']));
        $vehicle = Money::add($amounts['maintenance'], Money::add($amounts['insurance'], Money::add($amounts['loan_interest'], $amounts['other_operating'])));
        $total = Money::add($trip, Money::add($driver, $vehicle));

        return [
            'trip_expenses' => [
                'diesel' => $amounts['diesel'],
                'loading_labour' => $amounts['loading_labour'],
                'unloading_labour' => $amounts['unloading_labour'],
                'entry_fee' => $amounts['entry_fee'],
                'gate_pass_fee' => $amounts['gate_pass_fee'],
                'weighbridge' => $amounts['weighbridge'],
                'toll' => $amounts['toll'],
                'parking' => $amounts['parking'],
                'other_trip' => $amounts['trip_operating'],
                'total' => $trip,
            ],
            'driver_expenses' => [
                'monthly_salary' => $amounts['driver_salary'],
                'daily_allowance' => $amounts['driver_allowance'],
                'daily_rate_wages' => $amounts['daily_rate_wages'],
                'total' => $driver,
            ],
            'vehicle_expenses' => [
                'insurance' => $amounts['insurance'],
                'maintenance' => $amounts['maintenance'],
                'loan_interest' => $amounts['loan_interest'],
                'other' => $amounts['other_operating'],
                'total' => $vehicle,
            ],
            'unclassified' => '0.00',
            'total' => $total,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function operationalContribution(int $companyId, int $vehicleId, string $from, string $to): array
    {
        $trips = Trip::query()
            ->where('company_id', $companyId)
            ->where('vehicle_id', $vehicleId)
            ->where(function ($q) use ($from, $to): void {
                $q->whereBetween('planned_start_date', [$from, $to])
                    ->orWhere(function ($qq) use ($from, $to): void {
                        $qq->whereNotNull('completed_at')
                            ->whereDate('completed_at', '>=', $from)
                            ->whereDate('completed_at', '<=', $to);
                    });
            })
            ->orderBy('id')
            ->get();

        $reports = [];
        $knownFreight = '0.00';
        $expenses = '0.00';
        $contribution = '0.00';
        $missing = 0;
        $complete = true;

        foreach ($trips as $trip) {
            $built = $this->roundTrips->build($trip);
            $reports[] = $built;
            $knownFreight = Money::add($knownFreight, $built['totals']['known_freight_subtotal']);
            $expenses = Money::add($expenses, $built['totals']['total_expense_amount']);
            $contribution = Money::add($contribution, $built['totals']['contribution_amount']);
            $missing += (int) $built['totals']['missing_freight_count'];
            if (! $built['totals']['profitability_complete']) {
                $complete = false;
            }
        }

        $pendingLoads = TripLoad::query()
            ->where('company_id', $companyId)
            ->whereIn('trip_id', $trips->pluck('id'))
            ->where(function ($q): void {
                $q->where('freight_amount_is_set', false)->orWhereNull('freight_amount');
            })
            ->where('is_empty_travel', false)
            ->count();

        return [
            'parent_trip_count' => $trips->count(),
            'round_trips' => $reports,
            'known_freight_subtotal' => $knownFreight,
            'total_eligible_expenses' => $expenses,
            'trip_contribution' => $contribution,
            'missing_freight_count' => $missing + $pendingLoads,
            'pending_freight' => $pendingLoads > 0 ? 'unknown' : '0.00',
            'profitability_complete' => $complete && $pendingLoads === 0,
            'cross_month_policy' => 'operational_and_accounting_dates_remain_distinct',
            'dr_a05_a06' => 'unresolved',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function companyUnallocated(int $companyId, string $from, string $to): array
    {
        $movements = $this->ledger->movements($companyId, $from, $to, null, true)
            ->filter(fn ($row): bool => $row->vehicle_id === null);

        $income = '0.00';
        $expense = '0.00';
        foreach ($movements as $row) {
            if ($row->classification === AccountClassification::Income->value) {
                $income = Money::add($income, Money::subtract($row->credit, $row->debit));
            }
            if ($row->classification === AccountClassification::Expense->value) {
                $expense = Money::add($expense, Money::subtract($row->debit, $row->credit));
            }
        }

        return [
            'recognized_income' => $income,
            'recognized_expenses' => $expense,
            'accounting_profit_or_loss' => Money::subtract($income, $expense),
            'allocation_rule' => 'reported_unallocated_not_invented',
        ];
    }

    private function sumClassification(
        int $companyId,
        string $from,
        string $to,
        AccountClassification $classification,
    ): string {
        $movements = $this->ledger->movements($companyId, $from, $to, null, true)
            ->filter(fn ($row): bool => $row->classification === $classification->value);

        $total = '0.00';
        foreach ($movements as $row) {
            if ($classification === AccountClassification::Income) {
                $total = Money::add($total, Money::subtract($row->credit, $row->debit));
            } else {
                $total = Money::add($total, Money::subtract($row->debit, $row->credit));
            }
        }

        return $total;
    }
}
