<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\LoanPaymentBreakdownStatus;
use App\Domain\Accounting\Models\DistributionRun;
use App\Domain\Accounting\Models\FastagTransaction;
use App\Domain\Accounting\Models\LoanPayment;
use App\Domain\Fleet\Models\DriverCompensationEntry;
use App\Domain\Trips\Models\DriverAdvanceSettlement;
use App\Domain\Trips\Models\TripAdvance;

/**
 * Phase 4E readiness signals for Phase 4F close / distribution — never posts distribution journals.
 */
final class FinancialReadinessService
{
    /**
     * @return array{
     *   ready_for_distribution_posting: bool,
     *   distribution_posting_blocked: true,
     *   issues: list<array{code: string, severity: string, message: string, impact: string}>
     * }
     */
    public function forCompany(int $companyId): array
    {
        $issues = [];

        $pendingComp = DriverCompensationEntry::query()
            ->where('company_id', $companyId)
            ->where(function ($q): void {
                $q->whereNull('posting_status')->orWhere('posting_status', 'unposted');
            })
            ->count();
        if ($pendingComp > 0) {
            $issues[] = [
                'code' => 'pending_driver_compensation',
                'severity' => 'warning',
                'message' => "{$pendingComp} compensation entr(y/ies) not accrued.",
                'impact' => 'operating_expense_incomplete',
            ];
        }

        $unpostedAdvances = TripAdvance::query()
            ->where('company_id', $companyId)
            ->where(function ($q): void {
                $q->whereNull('posting_status')->orWhere('posting_status', 'unposted');
            })
            ->count();
        if ($unpostedAdvances > 0) {
            $issues[] = [
                'code' => 'unposted_driver_advances',
                'severity' => 'info',
                'message' => "{$unpostedAdvances} driver advance(s) not journalled.",
                'impact' => 'advance_asset_incomplete',
            ];
        }

        $openSettlements = DriverAdvanceSettlement::query()
            ->where('company_id', $companyId)
            ->where('status', '!=', 'settled')
            ->whereRaw('outstanding_amount > 0')
            ->count();
        if ($openSettlements > 0) {
            $issues[] = [
                'code' => 'unsettled_driver_advances',
                'severity' => 'warning',
                'message' => "{$openSettlements} advance settlement(s) still outstanding.",
                'impact' => 'closing_policy_pending',
            ];
        }

        $pendingLoans = LoanPayment::query()
            ->where('company_id', $companyId)
            ->where('breakdown_status', LoanPaymentBreakdownStatus::Pending)
            ->count();
        if ($pendingLoans > 0) {
            $issues[] = [
                'code' => 'unknown_loan_breakdowns',
                'severity' => 'blocker',
                'message' => "{$pendingLoans} EMI payment(s) lack principal/interest classification (DR-A08).",
                'impact' => 'interest_expense_unknown',
            ];
        }

        $lockedRuns = DistributionRun::query()
            ->where('company_id', $companyId)
            ->where('status', 'snapshot_locked')
            ->where('posting_status', '!=', 'posted')
            ->count();
        if ($lockedRuns > 0) {
            $issues[] = [
                'code' => 'distribution_snapshots_unposted',
                'severity' => 'info',
                'message' => "{$lockedRuns} locked distribution snapshot(s); journal posting remains blocked.",
                'impact' => 'partner_balances_unchanged',
            ];
        }

        // FASTag without matching toll/recharge imbalance is informational only.
        $fastagCount = FastagTransaction::query()->where('company_id', $companyId)->count();
        if ($fastagCount === 0) {
            $issues[] = [
                'code' => 'no_fastag_activity',
                'severity' => 'info',
                'message' => 'No FASTag transactions recorded for readiness review.',
                'impact' => 'toll_expense_may_be_incomplete',
            ];
        }

        $hasBlocker = collect($issues)->contains(fn (array $i): bool => $i['severity'] === 'blocker');

        return [
            'ready_for_distribution_posting' => false,
            'distribution_posting_blocked' => true,
            'blocking_code' => 'distribution_posting_policy_blocked',
            'has_blockers' => $hasBlocker,
            'issues' => $issues,
        ];
    }
}
