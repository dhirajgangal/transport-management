<?php

namespace App\Domain\Accounting\Services\Reporting;

use App\Domain\Accounting\Enums\MonthlyClosingStatus;
use App\Domain\Accounting\Enums\ReportSnapshotStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\AccountingPeriod;
use App\Domain\Accounting\Models\FinancialReportSnapshot;
use App\Domain\Accounting\Models\MonthlyClosing;
use App\Domain\Accounting\Models\MonthlyClosingCheck;
use App\Domain\Accounting\Services\AccountingPeriodService;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class MonthlyClosingService
{
    public function __construct(
        private readonly AccountingPeriodService $periods,
        private readonly MonthlyClosingReadinessService $readiness,
        private readonly ProfitAndLossReportService $pnl,
        private readonly FinancialStatementService $statements,
    ) {}

    /**
     * @return list<MonthlyClosing>
     */
    public function list(int $companyId): array
    {
        return MonthlyClosing::query()
            ->where('company_id', $companyId)
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->limit(120)
            ->get()
            ->all();
    }

    public function prepare(int $companyId, string $periodCode, User $actor, ?string $notes = null): MonthlyClosing
    {
        return DB::transaction(function () use ($companyId, $periodCode, $actor, $notes) {
            $period = $this->periods->ensureMonthlyPeriod($companyId, $periodCode.'-01', $actor);

            $existing = MonthlyClosing::query()
                ->where('company_id', $companyId)
                ->where('accounting_period_id', $period->id)
                ->where('scope_type', 'company')
                ->whereNull('scope_id')
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if ($existing->status === MonthlyClosingStatus::Closed) {
                    throw new AccountingException('Period closing already finalized.', 'duplicate_closing', 409);
                }

                return $existing;
            }

            $readiness = $this->readiness->forPeriod($companyId, $periodCode);

            $closing = MonthlyClosing::query()->create([
                'company_id' => $companyId,
                'accounting_period_id' => $period->id,
                'period_code' => $periodCode,
                'year' => (int) $period->year,
                'month' => (int) $period->month,
                'status' => MonthlyClosingStatus::Draft,
                'scope_type' => 'company',
                'scope_id' => null,
                'readiness_payload' => $readiness,
                'has_blocking_issues' => (bool) $readiness['has_blockers'],
                'final_close_blocked' => true,
                'final_close_block_code' => 'closing_policy_blocked',
                'prepared_at' => now(),
                'prepared_by' => $actor->id,
                'notes' => $notes,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->syncChecks($closing, $readiness['issues']);

            return $closing->fresh(['checks']);
        });
    }

    public function validate(MonthlyClosing $closing, User $actor): MonthlyClosing
    {
        return DB::transaction(function () use ($closing, $actor) {
            $locked = MonthlyClosing::query()->whereKey($closing->id)->lockForUpdate()->firstOrFail();
            $this->assertMutable($locked);

            $readiness = $this->readiness->forPeriod((int) $locked->company_id, (string) $locked->period_code);
            $locked->forceFill([
                'status' => MonthlyClosingStatus::Validating,
                'readiness_payload' => $readiness,
                'has_blocking_issues' => (bool) $readiness['has_blockers'],
                'validated_at' => now(),
                'validated_by' => $actor->id,
                'updated_by' => $actor->id,
            ])->save();

            MonthlyClosingCheck::query()->where('monthly_closing_id', $locked->id)->delete();
            $this->syncChecks($locked, $readiness['issues']);

            return $locked->fresh(['checks']);
        });
    }

    public function calculate(MonthlyClosing $closing, User $actor): MonthlyClosing
    {
        return DB::transaction(function () use ($closing, $actor) {
            $locked = MonthlyClosing::query()->whereKey($closing->id)->lockForUpdate()->firstOrFail();
            $this->assertMutable($locked);

            $companyId = (int) $locked->company_id;
            $periodCode = (string) $locked->period_code;
            [$from, $to] = $this->pnl->periodBounds($periodCode);

            $preview = [
                'company_profit' => $this->pnl->monthlyCompany($companyId, $periodCode),
                'trial_balance' => $this->statements->trialBalance($companyId, $to, $from),
                'cash_flow' => $this->statements->cashFlow($companyId, $from, $to),
                'profit_and_loss' => $this->statements->profitAndLoss($companyId, $from, $to),
                'distribution_posting_blocked' => true,
            ];

            $snapshot = FinancialReportSnapshot::query()->create([
                'company_id' => $companyId,
                'monthly_closing_id' => $locked->id,
                'accounting_period_id' => $locked->accounting_period_id,
                'report_type' => 'monthly_closing_preview',
                'period_code' => $periodCode,
                'from_date' => $from,
                'to_date' => $to,
                'status' => ReportSnapshotStatus::Preview,
                'is_immutable' => false,
                'input_hash' => hash('sha256', json_encode($preview)),
                'payload' => $preview,
                'created_by' => $actor->id,
            ]);

            $locked->forceFill([
                'status' => MonthlyClosingStatus::Calculated,
                'preview_payload' => $preview,
                'report_snapshot_id' => $snapshot->id,
                'calculated_at' => now(),
                'calculated_by' => $actor->id,
                'updated_by' => $actor->id,
            ])->save();

            return $locked->fresh(['checks', 'snapshot']);
        });
    }

    public function review(MonthlyClosing $closing, User $actor): MonthlyClosing
    {
        return DB::transaction(function () use ($closing, $actor) {
            $locked = MonthlyClosing::query()->whereKey($closing->id)->lockForUpdate()->firstOrFail();
            $this->assertMutable($locked);

            if ($locked->calculated_at === null) {
                throw new AccountingException('Calculate closing preview before review.', 'closing_not_calculated', 422);
            }

            $readiness = $this->readiness->forPeriod((int) $locked->company_id, (string) $locked->period_code);
            $eligible = ! (bool) $readiness['has_blockers'];

            $locked->forceFill([
                'status' => $eligible
                    ? MonthlyClosingStatus::EligibleForClosing
                    : MonthlyClosingStatus::UnderReview,
                'readiness_payload' => $readiness,
                'has_blocking_issues' => (bool) $readiness['has_blockers'],
                'reviewed_at' => now(),
                'reviewed_by' => $actor->id,
                'updated_by' => $actor->id,
            ])->save();

            // Vehicle/group report review must not lock the company period.
            return $locked->fresh(['checks', 'snapshot']);
        });
    }

    /**
     * Attempt final close. While DR-A16 (and related) remain open, always blocked.
     */
    public function attemptFinalize(MonthlyClosing $closing, User $actor): MonthlyClosing
    {
        return DB::transaction(function () use ($closing, $actor) {
            $locked = MonthlyClosing::query()->whereKey($closing->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === MonthlyClosingStatus::Closed) {
                throw new AccountingException('Period already closed.', 'duplicate_closing', 409);
            }

            $readiness = $this->readiness->forPeriod((int) $locked->company_id, (string) $locked->period_code);
            $locked->forceFill([
                'readiness_payload' => $readiness,
                'has_blocking_issues' => true,
                'final_close_blocked' => true,
                'final_close_block_code' => 'closing_policy_blocked',
                'status' => MonthlyClosingStatus::AwaitingApproval,
                'updated_by' => $actor->id,
            ])->save();

            throw new AccountingException(
                'Final month closing is blocked until DR-A16 and related closing policies are approved.',
                'closing_policy_blocked',
                422,
            );
        });
    }

    /**
     * Technical period lock helper used when an eligible lock is explicitly requested
     * via accounting periods (Case L). Does not mark monthly closing as financially final.
     */
    public function lockAccountingPeriod(MonthlyClosing $closing, User $actor): MonthlyClosing
    {
        return DB::transaction(function () use ($closing, $actor) {
            $locked = MonthlyClosing::query()->whereKey($closing->id)->lockForUpdate()->firstOrFail();
            $period = AccountingPeriod::query()
                ->where('company_id', $locked->company_id)
                ->whereKey($locked->accounting_period_id)
                ->lockForUpdate()
                ->firstOrFail();
            $this->periods->lockPeriod($period, $actor);

            if ($locked->report_snapshot_id) {
                FinancialReportSnapshot::query()->whereKey($locked->report_snapshot_id)->update([
                    'is_immutable' => true,
                    'status' => ReportSnapshotStatus::Final->value,
                    'finalized_at' => now(),
                ]);
            }

            return $locked->fresh(['checks', 'snapshot', 'period']);
        });
    }

    private function assertMutable(MonthlyClosing $closing): void
    {
        if ($closing->status === MonthlyClosingStatus::Closed) {
            throw new AccountingException('Closed monthly closing cannot be modified.', 'period_locked', 422);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $issues
     */
    private function syncChecks(MonthlyClosing $closing, array $issues): void
    {
        foreach ($issues as $issue) {
            MonthlyClosingCheck::query()->create([
                'company_id' => $closing->company_id,
                'monthly_closing_id' => $closing->id,
                'check_code' => (string) ($issue['code'] ?? 'unknown'),
                'severity' => (string) ($issue['severity'] ?? 'info'),
                'status' => 'open',
                'source_type' => $issue['source_type'] ?? null,
                'source_id' => isset($issue['source_id']) ? (string) $issue['source_id'] : null,
                'message' => (string) ($issue['message'] ?? ''),
                'impact' => $issue['impact'] ?? null,
                'meta' => $issue['meta'] ?? null,
            ]);
        }
    }
}
