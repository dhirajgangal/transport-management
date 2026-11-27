<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Accounting\Models\JournalEntryLine;
use App\Domain\Shared\Support\Money;
use Illuminate\Support\Facades\DB;

final class AccountingReconciliationService
{
    /**
     * @return array<string, mixed>
     */
    public function run(int $companyId): array
    {
        $totals = JournalEntryLine::query()
            ->where('company_id', $companyId)
            ->selectRaw('COALESCE(SUM(debit),0) as debit_total, COALESCE(SUM(credit),0) as credit_total')
            ->first();

        $debitTotal = Money::toApiString($totals->debit_total ?? '0');
        $creditTotal = Money::toApiString($totals->credit_total ?? '0');

        $unbalancedJournals = JournalEntry::query()
            ->where('company_id', $companyId)
            ->whereRaw('total_debit <> total_credit')
            ->pluck('id')
            ->all();

        $orphanLines = JournalEntryLine::query()
            ->where('journal_entry_lines.company_id', $companyId)
            ->whereNotExists(function ($q): void {
                $q->select(DB::raw(1))
                    ->from('accounts')
                    ->whereColumn('accounts.id', 'journal_entry_lines.account_id')
                    ->whereColumn('accounts.company_id', 'journal_entry_lines.company_id');
            })
            ->count();

        $duplicateSources = DB::table('financial_source_postings')
            ->where('company_id', $companyId)
            ->select('source_type', 'source_id', 'purpose', DB::raw('COUNT(*) as aggregate_count'))
            ->groupBy('source_type', 'source_id', 'purpose')
            ->having('aggregate_count', '>', 1)
            ->get()
            ->map(fn ($row): array => [
                'source_type' => (string) $row->source_type,
                'source_id' => (string) $row->source_id,
                'purpose' => (string) $row->purpose,
                'count' => (int) $row->aggregate_count,
            ])
            ->all();

        $brokenReversals = JournalEntry::query()
            ->where('company_id', $companyId)
            ->whereNotNull('reverses_journal_entry_id')
            ->whereDoesntHave('reverses')
            ->count();

        $inactivePostedAccounts = Account::query()
            ->where('company_id', $companyId)
            ->where('is_active', false)
            ->whereHas('lines')
            ->count();

        $checks = [
            'debits_equal_credits' => Money::compare($debitTotal, $creditTotal) === 0,
            'unbalanced_journal_count' => count($unbalancedJournals),
            'orphan_line_count' => $orphanLines,
            'duplicate_source_count' => count($duplicateSources),
            'broken_reversal_count' => $brokenReversals,
            'inactive_accounts_with_lines' => $inactivePostedAccounts,
        ];

        $ok = $checks['debits_equal_credits']
            && $checks['unbalanced_journal_count'] === 0
            && $checks['orphan_line_count'] === 0
            && $checks['duplicate_source_count'] === 0
            && $checks['broken_reversal_count'] === 0;

        return [
            'company_id' => $companyId,
            'status' => $ok ? 'verified_synthetic' : 'issues_found',
            'disclaimer' => 'Synthetic/engine reconciliation only — does not certify customer book completeness.',
            'totals' => [
                'debit_total' => $debitTotal,
                'credit_total' => $creditTotal,
            ],
            'checks' => $checks,
            'unbalanced_journal_ids' => $unbalancedJournals,
            'duplicate_sources' => $duplicateSources,
        ];
    }
}
