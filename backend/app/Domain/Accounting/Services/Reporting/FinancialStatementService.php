<?php

namespace App\Domain\Accounting\Services\Reporting;

use App\Domain\Accounting\Enums\AccountClassification;
use App\Domain\Accounting\Enums\DistributionRunStatus;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\DistributionRun;
use App\Domain\Accounting\Models\DistributionRunItem;
use App\Domain\Accounting\Models\FastagAccount;
use App\Domain\Accounting\Models\PartnerCapitalAccount;
use App\Domain\Accounting\Models\PartnerCurrentAccount;
use App\Domain\Accounting\Models\VehicleLoan;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Trips\Models\DriverAdvanceSettlement;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;

final class FinancialStatementService
{
    public function __construct(private readonly JournalLedgerQuery $ledger) {}

    /**
     * @return array<string, mixed>
     */
    public function trialBalance(int $companyId, ?string $asOf = null, ?string $fromDate = null): array
    {
        $tb = $this->ledger->trialBalance($companyId, $asOf, $fromDate);

        return [
            'report_type' => 'trial_balance',
            'status' => 'draft',
            ...$tb,
            'source_of_truth' => 'posted_journal_entries',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function profitAndLoss(int $companyId, string $fromDate, string $toDate): array
    {
        $tb = $this->ledger->trialBalance($companyId, $toDate, $fromDate);
        $income = '0.00';
        $expense = '0.00';
        $incomeLines = [];
        $expenseLines = [];

        foreach ($tb['lines'] as $line) {
            if ($line['classification'] === AccountClassification::Income->value) {
                $income = Money::add($income, $line['balance']);
                $incomeLines[] = $line;
            }
            if ($line['classification'] === AccountClassification::Expense->value) {
                $expense = Money::add($expense, $line['balance']);
                $expenseLines[] = $line;
            }
        }

        return [
            'report_type' => 'profit_and_loss',
            'status' => 'draft',
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'income_lines' => $incomeLines,
            'expense_lines' => $expenseLines,
            'total_income' => $income,
            'total_expenses' => $expense,
            'accounting_profit_or_loss' => Money::subtract($income, $expense),
            'not_distributable_basis' => true,
        ];
    }

    /**
     * Balance sheet foundation from posted classifications — not a complete statutory BS.
     *
     * @return array<string, mixed>
     */
    public function balanceSheet(int $companyId, ?string $asOf = null): array
    {
        $asOf ??= BusinessDate::today($companyId);
        $tb = $this->ledger->trialBalance($companyId, $asOf);

        $assets = [];
        $liabilities = [];
        $equity = [];
        $assetTotal = '0.00';
        $liabilityTotal = '0.00';
        $equityTotal = '0.00';

        foreach ($tb['lines'] as $line) {
            if ($line['classification'] === AccountClassification::Asset->value) {
                $assets[] = $line;
                $assetTotal = Money::add($assetTotal, $line['balance']);
            }
            if ($line['classification'] === AccountClassification::Liability->value) {
                $liabilities[] = $line;
                $liabilityTotal = Money::add($liabilityTotal, $line['balance']);
            }
            if ($line['classification'] === AccountClassification::Equity->value) {
                $equity[] = $line;
                $equityTotal = Money::add($equityTotal, $line['balance']);
            }
        }

        // Period P&amp;L rolls into equity presentation for foundation only.
        $pl = $this->profitAndLoss($companyId, '1970-01-01', $asOf);
        $retainedProxy = $pl['accounting_profit_or_loss'];
        $equityWithPl = Money::add($equityTotal, $retainedProxy);
        $liabilityPlusEquity = Money::add($liabilityTotal, $equityWithPl);

        return [
            'report_type' => 'balance_sheet',
            'status' => 'draft',
            'as_of' => $asOf,
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $equity,
            'totals' => [
                'assets' => $assetTotal,
                'liabilities' => $liabilityTotal,
                'equity' => $equityTotal,
                'period_pl_included_in_equity_presentation' => $retainedProxy,
                'equity_including_pl' => $equityWithPl,
                'liabilities_plus_equity' => $liabilityPlusEquity,
                'equation_holds' => Money::compare($assetTotal, $liabilityPlusEquity) === 0,
            ],
            'limitations' => [
                'not_complete_statutory_accounts' => true,
                'capitalization_policy_blocked' => true,
                'depreciation_unresolved' => true,
                'opening_balances_may_be_incomplete' => true,
            ],
            'supplemental_balances' => $this->supplementalBalances($companyId),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function cashFlow(int $companyId, string $fromDate, string $toDate): array
    {
        $cash = $this->ledger->accountNetMovement($companyId, '1000', $fromDate, $toDate);
        $bank = $this->ledger->accountNetMovement($companyId, '1010', $fromDate, $toDate);
        $loanPrincipalReduction = $this->creditMovement($companyId, '2500', $fromDate, $toDate);
        $fastagRecharge = $this->debitMovement($companyId, '1300', $fromDate, $toDate);
        $capitalIn = $this->creditMovement($companyId, '3100', $fromDate, $toDate);
        $capitalOut = $this->debitMovement($companyId, '3100', $fromDate, $toDate);

        return [
            'report_type' => 'cash_flow',
            'status' => 'draft',
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'cash_movement' => $cash,
            'bank_movement' => $bank,
            'net_cash_and_bank_movement' => Money::add($cash, $bank),
            'non_operating_cash_items' => [
                'loan_principal_repayment' => $loanPrincipalReduction,
                'fastag_recharge' => $fastagRecharge,
                'partner_capital_in' => $capitalIn,
                'partner_capital_out' => $capitalOut,
            ],
            'notes' => [
                'cash_flow_is_not_accounting_profit',
                'loan_principal_and_fastag_recharge_are_not_operating_expenses',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function annualProfit(int $companyId, string $yearStart, string $yearEnd): array
    {
        $start = CarbonImmutable::parse($yearStart)->startOfMonth();
        $end = CarbonImmutable::parse($yearEnd)->startOfMonth();
        $months = [];
        $cursor = $start;
        $sumProfit = '0.00';
        $incompleteMonths = 0;

        while ($cursor->lessThanOrEqualTo($end)) {
            $code = $cursor->format('Y-m');
            $from = $cursor->toDateString();
            $to = $cursor->endOfMonth()->toDateString();
            $pl = $this->profitAndLoss($companyId, $from, $to);
            $dist = $this->distributionSummaryForPeriod($companyId, $code);
            $incomplete = $dist['incomplete'] || Money::compare($pl['total_income'], '0.00') === 0
                && Money::compare($pl['total_expenses'], '0.00') === 0;
            if ($incomplete) {
                $incompleteMonths++;
            }
            $months[] = [
                'period_code' => $code,
                'accounting_profit_or_loss' => $pl['accounting_profit_or_loss'],
                'distribution' => $dist,
                'status' => $incomplete ? 'incomplete' : 'available',
                'finalized' => false,
            ];
            if (! $incomplete) {
                $sumProfit = Money::add($sumProfit, $pl['accounting_profit_or_loss']);
            }
            $cursor = $cursor->addMonth()->startOfMonth();
        }

        return [
            'report_type' => 'annual_profit',
            'status' => 'draft',
            'year_start' => $yearStart,
            'year_end' => $yearEnd,
            'months' => $months,
            'totals' => [
                'available_months_accounting_profit' => $sumProfit,
                'incomplete_month_count' => $incompleteMonths,
                'incomplete_months_not_treated_as_finalized_losses' => true,
            ],
            'historical_scheme_versions_preserved' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function annualDistribution(int $companyId, string $yearStart, string $yearEnd): array
    {
        $annual = $this->annualProfit($companyId, $yearStart, $yearEnd);
        $beneficiaryTotals = [];

        foreach ($annual['months'] as $month) {
            foreach ($month['distribution']['beneficiary_totals'] ?? [] as $row) {
                $key = (string) ($row['beneficiary_key'] ?? $row['partner_id'] ?? 'unknown');
                $beneficiaryTotals[$key] = Money::add(
                    $beneficiaryTotals[$key] ?? '0.00',
                    (string) ($row['amount'] ?? '0.00'),
                );
            }
        }

        return [
            'report_type' => 'annual_distribution',
            'status' => 'draft',
            'year_start' => $yearStart,
            'year_end' => $yearEnd,
            'months' => $annual['months'],
            'consolidated_beneficiary_totals' => collect($beneficiaryTotals)
                ->map(fn (string $amount, string $key): array => [
                    'beneficiary_key' => $key,
                    'amount' => $amount,
                    'signed' => true,
                ])
                ->values()
                ->all(),
            'distribution_posting_blocked' => true,
            'negative_allocations_remain_signed' => true,
            'no_automatic_partner_receivable_from_negative' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function distributionSummaryForPeriod(int $companyId, string $periodCode): array
    {
        $runs = DistributionRun::query()
            ->where('company_id', $companyId)
            ->where('period_label', $periodCode)
            ->orderBy('id')
            ->get();

        if ($runs->isEmpty()) {
            return [
                'incomplete' => true,
                'simulated' => false,
                'preview' => false,
                'approved_basis' => false,
                'posted' => false,
                'beneficiary_totals' => [],
                'scheme_version_ids' => [],
            ];
        }

        $items = DistributionRunItem::query()
            ->where('company_id', $companyId)
            ->whereIn('distribution_run_id', $runs->pluck('id'))
            ->get();

        $totals = [];
        foreach ($items as $item) {
            $key = (string) ($item->partner_id ?? $item->beneficiary_key ?? $item->id);
            $amount = Money::toApiString($item->amount ?? '0');
            $totals[$key] = Money::add($totals[$key] ?? '0.00', $amount);
        }

        $statusOf = static fn ($r): string => EnumValue::toString($r->status) ?? '';

        return [
            'incomplete' => false,
            'simulated' => $runs->contains(fn ($r) => $statusOf($r) === DistributionRunStatus::Preview->value),
            'preview' => $runs->contains(fn ($r) => in_array($statusOf($r), [
                DistributionRunStatus::Preview->value,
                DistributionRunStatus::Calculated->value,
            ], true)),
            'approved_basis' => $runs->contains(
                fn ($r) => $statusOf($r) === DistributionRunStatus::SnapshotLocked->value,
            ),
            'posted' => false,
            'beneficiary_totals' => collect($totals)->map(fn (string $a, string $k): array => [
                'beneficiary_key' => $k,
                'amount' => $a,
            ])->values()->all(),
            'scheme_version_ids' => $runs->pluck('distribution_scheme_version_id')->filter()->unique()->values()->all(),
            'run_ids' => $runs->pluck('id')->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function supplementalBalances(int $companyId): array
    {
        $loans = VehicleLoan::query()->where('company_id', $companyId)->get()
            ->map(fn (VehicleLoan $l): array => [
                'id' => $l->id,
                'outstanding_principal' => Money::toApiString($l->outstanding_principal ?? '0'),
            ])->all();

        $fastag = FastagAccount::query()->where('company_id', $companyId)->get()
            ->map(fn (FastagAccount $a): array => [
                'id' => $a->id,
                'opening_balance' => Money::toApiString($a->opening_balance ?? '0'),
                'gl_prepaid_balance' => $this->accountBalanceCode($companyId, '1300'),
            ])->all();

        $capital = PartnerCapitalAccount::query()->where('company_id', $companyId)->get()
            ->map(fn (PartnerCapitalAccount $a): array => [
                'id' => $a->id,
                'partner_id' => $a->partner_id,
                'opening_balance' => Money::toApiString($a->opening_balance ?? '0'),
            ])->all();

        $current = PartnerCurrentAccount::query()->where('company_id', $companyId)->get()
            ->map(fn (PartnerCurrentAccount $a): array => [
                'id' => $a->id,
                'partner_id' => $a->partner_id,
                'opening_balance' => Money::toApiString($a->opening_balance ?? '0'),
            ])->all();

        $advances = DriverAdvanceSettlement::query()
            ->where('company_id', $companyId)
            ->whereRaw('outstanding_amount > 0')
            ->get()
            ->map(fn (DriverAdvanceSettlement $s): array => [
                'id' => $s->id,
                'outstanding_amount' => Money::toApiString($s->outstanding_amount ?? '0'),
            ])->all();

        return [
            'vehicle_loans' => $loans,
            'fastag_accounts' => $fastag,
            'partner_capital' => $capital,
            'partner_current' => $current,
            'driver_advance_outstanding' => $advances,
            'gl_salary_payable' => $this->accountBalanceCode($companyId, '2100'),
            'gl_compensation_payable' => $this->accountBalanceCode($companyId, '2110'),
            'gl_reimbursement_payable' => $this->accountBalanceCode($companyId, '2200'),
            'gl_driver_advances' => $this->accountBalanceCode($companyId, '1200'),
        ];
    }

    private function accountBalanceCode(int $companyId, string $code): string
    {
        return $this->ledger->accountNetMovement($companyId, $code, null, null);
    }

    private function debitMovement(int $companyId, string $code, string $from, string $to): string
    {
        $accountId = Account::query()->where('company_id', $companyId)->where('code', $code)->value('id');
        if ($accountId === null) {
            return '0.00';
        }
        $tb = $this->ledger->trialBalance($companyId, $to, $from);
        foreach ($tb['lines'] as $line) {
            if ((int) $line['account_id'] === (int) $accountId) {
                return $line['debit'];
            }
        }

        return '0.00';
    }

    private function creditMovement(int $companyId, string $code, string $from, string $to): string
    {
        $accountId = Account::query()->where('company_id', $companyId)->where('code', $code)->value('id');
        if ($accountId === null) {
            return '0.00';
        }
        $tb = $this->ledger->trialBalance($companyId, $to, $from);
        foreach ($tb['lines'] as $line) {
            if ((int) $line['account_id'] === (int) $accountId) {
                return $line['credit'];
            }
        }

        return '0.00';
    }
}
