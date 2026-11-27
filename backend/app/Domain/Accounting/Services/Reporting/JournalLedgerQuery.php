<?php

namespace App\Domain\Accounting\Services\Reporting;

use App\Domain\Accounting\Enums\AccountClassification;
use App\Domain\Accounting\Enums\JournalEntryStatus;
use App\Domain\Accounting\Models\Account;
use App\Domain\Shared\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Shared journal-derived ledger aggregation for Phase 4F reports (BCMath via Money).
 * Uses query builder (not Eloquent aliases) to avoid BelongsToCompany table-name clashes.
 */
final class JournalLedgerQuery
{
    /**
     * @return Collection<int, \stdClass>
     */
    public function movements(
        int $companyId,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?int $vehicleId = null,
        bool $includeUnallocated = true,
    ): Collection {
        $q = DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'jel.account_id')
            ->where('jel.company_id', $companyId)
            ->where('je.company_id', $companyId)
            ->where('je.status', JournalEntryStatus::Posted->value)
            ->when($fromDate !== null, fn ($qq) => $qq->whereDate('je.accounting_date', '>=', $fromDate))
            ->when($toDate !== null, fn ($qq) => $qq->whereDate('je.accounting_date', '<=', $toDate));

        if ($vehicleId !== null) {
            $q->where('jel.vehicle_id', $vehicleId);
        } elseif (! $includeUnallocated) {
            $q->whereNotNull('jel.vehicle_id');
        }

        $rows = $q->groupBy('jel.account_id', 'a.code', 'a.name', 'a.classification', 'jel.vehicle_id')
            ->orderBy('a.code')
            ->select([
                'jel.account_id',
                'a.code',
                'a.name',
                'a.classification',
                'jel.vehicle_id',
                DB::raw('COALESCE(SUM(jel.debit),0) as debit'),
                DB::raw('COALESCE(SUM(jel.credit),0) as credit'),
            ])
            ->get();

        return $rows->map(function ($row) {
            $row->debit = Money::toApiString($row->debit ?? '0');
            $row->credit = Money::toApiString($row->credit ?? '0');
            $row->vehicle_id = $row->vehicle_id !== null ? (int) $row->vehicle_id : null;
            $row->account_id = (int) $row->account_id;
            $row->classification = (string) $row->classification;

            return $row;
        });
    }

    /**
     * @return array{
     *   as_of: ?string,
     *   from_date: ?string,
     *   lines: list<array{account_id:int,code:string,name:string,classification:string,debit:string,credit:string,balance:string}>,
     *   total_debit: string,
     *   total_credit: string,
     *   balanced: bool
     * }
     */
    public function trialBalance(int $companyId, ?string $asOf = null, ?string $fromDate = null): array
    {
        $q = DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'jel.account_id')
            ->where('jel.company_id', $companyId)
            ->where('je.status', JournalEntryStatus::Posted->value)
            ->when($fromDate !== null, fn ($qq) => $qq->whereDate('je.accounting_date', '>=', $fromDate))
            ->when($asOf !== null, fn ($qq) => $qq->whereDate('je.accounting_date', '<=', $asOf))
            ->groupBy('jel.account_id', 'a.code', 'a.name', 'a.classification')
            ->orderBy('a.code')
            ->select([
                'jel.account_id',
                'a.code',
                'a.name',
                'a.classification',
                DB::raw('COALESCE(SUM(jel.debit),0) as debit'),
                DB::raw('COALESCE(SUM(jel.credit),0) as credit'),
            ]);

        $lines = [];
        $totalDebit = '0.00';
        $totalCredit = '0.00';

        foreach ($q->get() as $row) {
            $debit = Money::toApiString($row->debit ?? '0');
            $credit = Money::toApiString($row->credit ?? '0');
            $classification = (string) $row->classification;
            $net = Money::subtract($debit, $credit);
            if (in_array($classification, [
                AccountClassification::Liability->value,
                AccountClassification::Equity->value,
                AccountClassification::Income->value,
            ], true)) {
                $balance = Money::subtract($credit, $debit);
            } else {
                $balance = $net;
            }

            $lines[] = [
                'account_id' => (int) $row->account_id,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'classification' => $classification,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => $balance,
            ];
            $totalDebit = Money::add($totalDebit, $debit);
            $totalCredit = Money::add($totalCredit, $credit);
        }

        return [
            'as_of' => $asOf,
            'from_date' => $fromDate,
            'lines' => $lines,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'balanced' => Money::compare($totalDebit, $totalCredit) === 0,
        ];
    }

    public function accountNetMovement(
        int $companyId,
        string $accountCode,
        ?string $fromDate,
        ?string $toDate,
        ?int $vehicleId = null,
    ): string {
        $account = Account::query()
            ->where('company_id', $companyId)
            ->where('code', $accountCode)
            ->first();
        if ($account === null) {
            return '0.00';
        }

        $q = DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->where('jel.company_id', $companyId)
            ->where('jel.account_id', $account->id)
            ->where('je.status', JournalEntryStatus::Posted->value)
            ->when($fromDate !== null, fn ($qq) => $qq->whereDate('je.accounting_date', '>=', $fromDate))
            ->when($toDate !== null, fn ($qq) => $qq->whereDate('je.accounting_date', '<=', $toDate))
            ->when($vehicleId !== null, fn ($qq) => $qq->where('jel.vehicle_id', $vehicleId));

        $row = $q->selectRaw('COALESCE(SUM(jel.debit),0) as d, COALESCE(SUM(jel.credit),0) as c')->first();
        $debit = Money::toApiString($row->d ?? '0');
        $credit = Money::toApiString($row->c ?? '0');

        $classification = $account->classification instanceof AccountClassification
            ? $account->classification->value
            : (string) $account->classification;

        if (in_array($classification, [
            AccountClassification::Income->value,
            AccountClassification::Liability->value,
            AccountClassification::Equity->value,
        ], true)) {
            return Money::subtract($credit, $debit);
        }

        return Money::subtract($debit, $credit);
    }
}
