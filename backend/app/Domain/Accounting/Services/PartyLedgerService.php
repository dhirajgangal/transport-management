<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\DocumentStatus;
use App\Domain\Accounting\Enums\RecognitionStatus;
use App\Domain\Accounting\Models\PartyReceipt;
use App\Domain\Accounting\Models\Receivable;
use App\Domain\Accounting\Support\CreditTerms;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;
use App\Support\BusinessDate;

final class PartyLedgerService
{
    /**
     * @param  array{from?: string|null, to?: string|null, vehicle_id?: int|null, trip_id?: int|null}  $filters
     * @return array<string, mixed>
     */
    public function statement(int $companyId, int $partyId, array $filters = []): array
    {
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;

        $receivables = Receivable::query()
            ->where('company_id', $companyId)
            ->where('party_id', $partyId)
            ->where('recognition_status', RecognitionStatus::Recognized)
            ->when($from, fn ($q) => $q->whereDate('accounting_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('accounting_date', '<=', $to))
            ->when(! empty($filters['vehicle_id']), fn ($q) => $q->where('vehicle_id', $filters['vehicle_id']))
            ->when(! empty($filters['trip_id']), fn ($q) => $q->where('trip_id', $filters['trip_id']))
            ->orderBy('accounting_date')
            ->orderBy('id')
            ->get();

        $receipts = PartyReceipt::query()
            ->where('company_id', $companyId)
            ->where('party_id', $partyId)
            ->where('status', DocumentStatus::Posted)
            ->when($from, fn ($q) => $q->whereDate('receipt_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('receipt_date', '<=', $to))
            ->orderBy('receipt_date')
            ->orderBy('id')
            ->get();

        $lines = [];
        foreach ($receivables as $row) {
            $lines[] = [
                'date' => DateValue::toDateString($row->accounting_date),
                'type' => 'freight_charge',
                'reference' => 'RECV-'.$row->id,
                'sequence' => [(int) $row->journal_entry_id, (int) $row->id],
                'trip_id' => $row->trip_id,
                'trip_load_id' => $row->trip_load_id,
                'vehicle_id' => $row->vehicle_id,
                'debit' => Money::toApiString($row->recognized_amount),
                'credit' => '0.00',
                'outstanding_on_doc' => Money::toApiString($row->outstanding_amount),
            ];
        }
        foreach ($receipts as $row) {
            $lines[] = [
                'date' => DateValue::toDateString($row->receipt_date),
                'type' => 'receipt',
                'reference' => 'RCPT-'.$row->id,
                'sequence' => [(int) $row->journal_entry_id, (int) $row->id],
                'trip_id' => null,
                'trip_load_id' => null,
                'vehicle_id' => null,
                'debit' => '0.00',
                'credit' => Money::toApiString($row->amount),
                'unallocated' => Money::toApiString($row->unallocated_amount),
            ];
        }

        // Same-day lines follow the order they were posted, never the reference text.
        usort($lines, fn (array $a, array $b): int => [$a['date'], ...$a['sequence']] <=> [$b['date'], ...$b['sequence']]);

        // A dated statement starts from everything that happened before it.
        $brought = '0.00';
        if ($from) {
            $charged = Receivable::query()
                ->where('company_id', $companyId)
                ->where('party_id', $partyId)
                ->where('recognition_status', RecognitionStatus::Recognized)
                ->whereDate('accounting_date', '<', $from)
                ->when(! empty($filters['vehicle_id']), fn ($q) => $q->where('vehicle_id', $filters['vehicle_id']))
                ->when(! empty($filters['trip_id']), fn ($q) => $q->where('trip_id', $filters['trip_id']))
                ->sum('recognized_amount');
            $received = PartyReceipt::query()
                ->where('company_id', $companyId)
                ->where('party_id', $partyId)
                ->where('status', DocumentStatus::Posted)
                ->whereDate('receipt_date', '<', $from)
                ->sum('amount');
            $brought = Money::subtract(Money::toApiString($charged), Money::toApiString($received));
        }

        $running = $brought;
        foreach ($lines as &$line) {
            $running = Money::add($running, Money::subtract($line['debit'], $line['credit']));
            $line['running_balance'] = $running;
            unset($line['sequence']);
        }
        unset($line);

        $outstanding = Receivable::query()
            ->where('company_id', $companyId)
            ->where('party_id', $partyId)
            ->where('recognition_status', RecognitionStatus::Recognized)
            ->sum('outstanding_amount');

        $unallocated = PartyReceipt::query()
            ->where('company_id', $companyId)
            ->where('party_id', $partyId)
            ->where('status', DocumentStatus::Posted)
            ->sum('unallocated_amount');

        return [
            'party_id' => $partyId,
            'lines' => $lines,
            'opening_balance' => $brought,
            'closing_balance' => $running,
            'outstanding_receivables' => Money::toApiString($outstanding),
            'unallocated_receipts' => Money::toApiString($unallocated),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function outstanding(int $companyId, int $partyId): array
    {
        $today = BusinessDate::today($companyId);
        $rows = Receivable::query()
            ->where('company_id', $companyId)
            ->where('party_id', $partyId)
            ->where('recognition_status', RecognitionStatus::Recognized)
            ->where('outstanding_amount', '>', 0)
            ->orderBy('accounting_date')
            ->orderBy('id')
            ->get()
            ->map(fn (Receivable $r): array => [
                'id' => $r->id,
                'trip_id' => $r->trip_id,
                'trip_load_id' => $r->trip_load_id,
                'vehicle_id' => $r->vehicle_id,
                'recognized_amount' => Money::toApiString($r->recognized_amount),
                'allocated_amount' => Money::toApiString($r->allocated_amount),
                'outstanding_amount' => Money::toApiString($r->outstanding_amount),
                'accounting_date' => DateValue::toDateString($r->accounting_date),
                'due_date' => DateValue::toDateString($r->due_date),
                'due_date_status' => $r->due_date === null ? 'missing_due_date' : 'set',
                'days_overdue' => CreditTerms::daysOverdue(DateValue::toDateString($r->due_date), $today),
            ]);

        $total = '0.00';
        $overdue = '0.00';
        $undated = '0.00';
        foreach ($rows as $row) {
            $total = Money::add($total, $row['outstanding_amount']);
            if ($row['days_overdue'] > 0) {
                $overdue = Money::add($overdue, $row['outstanding_amount']);
            }
            if ($row['due_date'] === null) {
                $undated = Money::add($undated, $row['outstanding_amount']);
            }
        }

        return [
            'party_id' => $partyId,
            'as_of' => $today,
            'overdue_total' => $overdue,
            'missing_due_date_total' => $undated,
            'receivables' => $rows->values()->all(),
            'total_outstanding' => $total,
        ];
    }
}
