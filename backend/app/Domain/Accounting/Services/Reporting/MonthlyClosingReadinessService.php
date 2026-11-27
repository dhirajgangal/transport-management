<?php

namespace App\Domain\Accounting\Services\Reporting;

use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Accounting\Services\AccountingReconciliationService;
use App\Domain\Accounting\Services\FinancialReadinessService;
use App\Domain\Shared\Support\Money;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripLoad;
use Carbon\CarbonImmutable;

/**
 * Central Phase 4F readiness for monthly closing — extends 4E signals; never invents close policy.
 */
final class MonthlyClosingReadinessService
{
    public function __construct(
        private readonly FinancialReadinessService $phase4e,
        private readonly AccountingReconciliationService $reconciliation,
        private readonly JournalLedgerQuery $ledger,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forPeriod(int $companyId, string $periodCode): array
    {
        [$from, $to] = $this->bounds($periodCode);
        $base = $this->phase4e->forCompany($companyId);
        $issues = $base['issues'];

        $missingFreight = TripLoad::query()
            ->where('company_id', $companyId)
            ->where('is_empty_travel', false)
            ->where(function ($q): void {
                $q->where('freight_amount_is_set', false)->orWhereNull('freight_amount');
            })
            ->whereHas('trip', function ($q) use ($from, $to): void {
                $q->whereBetween('planned_start_date', [$from, $to]);
            })
            ->count();

        if ($missingFreight > 0) {
            $issues[] = [
                'code' => 'missing_freight_amounts',
                'severity' => 'blocker',
                'message' => "{$missingFreight} freight load(s) missing amount in period {$periodCode}.",
                'impact' => 'profitability_incomplete',
                'source_type' => 'trip_load',
                'source_id' => null,
            ];
        }

        $incompleteTrips = Trip::query()
            ->where('company_id', $companyId)
            ->whereBetween('planned_start_date', [$from, $to])
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->count();
        if ($incompleteTrips > 0) {
            $issues[] = [
                'code' => 'incomplete_operational_trips',
                'severity' => 'warning',
                'message' => "{$incompleteTrips} trip(s) not completed in operational view.",
                'impact' => 'operational_incomplete',
            ];
        }

        $recon = $this->reconciliation->run($companyId);
        $reconOk = ($recon['status'] ?? '') === 'verified_synthetic';
        if (! $reconOk) {
            $issues[] = [
                'code' => 'reconciliation_failed',
                'severity' => 'blocker',
                'message' => 'Company reconciliation checks failed.',
                'impact' => 'journal_integrity',
                'meta' => $recon['checks'] ?? [],
            ];
        }

        $tb = $this->ledger->trialBalance($companyId, $to, $from);
        if (! $tb['balanced']) {
            $issues[] = [
                'code' => 'trial_balance_unbalanced',
                'severity' => 'blocker',
                'message' => 'Period trial balance debit/credit mismatch.',
                'impact' => 'journal_integrity',
            ];
        }

        // Unresolved closing-finalization policy (DR-A16) — always present until decided.
        $issues[] = [
            'code' => 'closing_finalization_policy_pending',
            'severity' => 'blocker',
            'message' => 'DR-A16 unresolved: when a month is financially final remains undecided.',
            'impact' => 'final_closing_blocked',
            'decision' => 'DR-A16',
        ];

        $issues[] = [
            'code' => 'revenue_recognition_policy_pending',
            'severity' => 'warning',
            'message' => 'DR-A05/A06 unresolved: auto revenue recognition and cross-month assignment remain blocked.',
            'impact' => 'recognition_incomplete',
            'decision' => 'DR-A05',
        ];

        $issues[] = [
            'code' => 'distribution_posting_policy_blocked',
            'severity' => 'info',
            'message' => 'Distribution journal posting remains blocked (DR-A01/A09/A17/A18).',
            'impact' => 'partner_balances_unchanged',
        ];

        $hasBlocker = collect($issues)->contains(fn (array $i): bool => ($i['severity'] ?? '') === 'blocker');

        return [
            'period_code' => $periodCode,
            'from_date' => $from,
            'to_date' => $to,
            'ready_for_final_closing' => false,
            'final_closing_blocked' => true,
            'blocking_code' => 'closing_policy_blocked',
            'ready_for_distribution_posting' => false,
            'distribution_posting_blocked' => true,
            'has_blockers' => $hasBlocker,
            'trial_balance_balanced' => $tb['balanced'],
            'reconciliation_ok' => $reconOk,
            'outstanding_balances_are_not_automatic_closing_errors' => true,
            'issues' => $issues,
            'period_activity' => [
                'posted_journal_count' => JournalEntry::query()
                    ->where('company_id', $companyId)
                    ->whereDate('accounting_date', '>=', $from)
                    ->whereDate('accounting_date', '<=', $to)
                    ->count(),
                'period_income' => collect($tb['lines'])
                    ->where('classification', 'income')
                    ->reduce(
                        fn (string $carry, array $line): string => Money::add($carry, $line['balance']),
                        '0.00',
                    ),
            ],
        ];
    }

    /**
     * @return array{0:string,1:string}
     */
    private function bounds(string $periodCode): array
    {
        $start = CarbonImmutable::createFromFormat('Y-m', $periodCode)->startOfMonth();

        return [$start->toDateString(), $start->endOfMonth()->toDateString()];
    }
}
