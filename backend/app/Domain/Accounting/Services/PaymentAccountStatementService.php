<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Models\JournalEntryLine;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;

final class PaymentAccountStatementService
{
    /**
     * @return array<string, mixed>
     */
    public function statement(int $companyId, int $paymentAccountId, ?string $from = null, ?string $to = null): array
    {
        $account = PaymentAccount::query()
            ->where('company_id', $companyId)
            ->whereKey($paymentAccountId)
            ->firstOrFail();

        $lines = JournalEntryLine::query()
            ->where('company_id', $companyId)
            ->where('payment_account_id', $paymentAccountId)
            ->whereHas('journalEntry', function ($q) use ($from, $to): void {
                if ($from !== null) {
                    $q->whereDate('accounting_date', '>=', $from);
                }
                if ($to !== null) {
                    $q->whereDate('accounting_date', '<=', $to);
                }
            })
            ->with('journalEntry')
            ->orderBy('id')
            ->get();

        $rows = [];
        $running = '0.00';
        foreach ($lines as $line) {
            $debit = Money::toApiString($line->debit);
            $credit = Money::toApiString($line->credit);
            // Asset cash/bank: debit increases balance.
            $running = Money::add($running, Money::subtract($debit, $credit));
            $rows[] = [
                'date' => DateValue::toDateString($line->journalEntry?->accounting_date),
                'journal_entry_id' => $line->journal_entry_id,
                'journal_number' => $line->journalEntry?->journal_number,
                'description' => $line->description,
                'debit' => $debit,
                'credit' => $credit,
                'running_balance' => $running,
            ];
        }

        return [
            'payment_account_id' => $account->id,
            'name' => $account->name,
            'gl_account_id' => $account->gl_account_id,
            'lines' => $rows,
            'closing_balance' => $running,
        ];
    }
}
