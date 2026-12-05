<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\DocumentStatus;
use App\Domain\Accounting\Models\DriverSalaryAdvance;
use App\Domain\Accounting\Models\DriverSalaryPayment;
use App\Domain\Accounting\Models\DriverSalaryRecord;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;

/**
 * The driver's salary account: accrued salary against money given (payments and advances).
 * Trip advances, trip pay and reimbursements are not part of it. Setting an advance against a
 * salary moves no money, so it does not change the balance. A positive balance is owed to the driver.
 */
final class DriverSalaryLedgerService
{
    public const TYPES = ['salary', 'payment', 'advance', 'withdrawal'];

    /**
     * Balances always run over the whole history; the filters only choose what is listed, and a
     * dated view carries forward everything before it.
     *
     * @param  array{from?: string|null, to?: string|null, type?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function statement(int $companyId, int $driverId, array $filters = []): array
    {
        $from = ($filters['from'] ?? null) ?: null;
        $to = ($filters['to'] ?? null) ?: null;
        $type = ($filters['type'] ?? null) ?: null;

        $records = DriverSalaryRecord::query()->where('company_id', $companyId)->where('driver_id', $driverId)->get();
        $advances = DriverSalaryAdvance::query()->where('company_id', $companyId)->where('driver_id', $driverId)->get();
        $payments = DriverSalaryPayment::query()->where('company_id', $companyId)
            ->whereIn('driver_salary_record_id', $records->pluck('id'))
            ->where('status', DocumentStatus::Posted->value)
            ->get();

        $entries = [];
        foreach ($records as $row) {
            $entries[] = [(string) DateValue::toDateString($row->period_end), (int) $row->accrual_journal_entry_id, $row->id, 'salary', $row->period_label, Money::toApiString($row->payable_amount), '0.00'];
        }
        foreach ($payments as $row) {
            $entries[] = [(string) DateValue::toDateString($row->payment_date), (int) $row->journal_entry_id, $row->id, 'payment', null, '0.00', Money::toApiString($row->amount)];
        }
        foreach ($advances as $row) {
            $entries[] = [(string) DateValue::toDateString($row->advance_date), (int) $row->journal_entry_id, $row->id, 'advance', null, '0.00', Money::toApiString($row->amount)];
        }
        usort($entries, fn (array $a, array $b): int => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);

        $balance = '0.00';
        $opening = '0.00';
        $closing = '0.00';
        $lines = [];
        $months = [];
        foreach ($entries as [$date, , $id, $kind, $label, $earned, $given]) {
            $before = $balance;
            $balance = Money::subtract(Money::add($balance, $earned), $given);
            if ($from !== null && $date < $from) {
                $opening = $closing = $balance;

                continue;
            }
            if ($to !== null && $date > $to) {
                continue;
            }
            $closing = $balance;
            $month = substr($date, 0, 7);
            $months[$month] ??= ['month' => $month, 'opening' => $before, 'earned' => '0.00', 'given' => '0.00', 'closing' => $before];
            $months[$month]['earned'] = Money::add($months[$month]['earned'], $earned);
            $months[$month]['given'] = Money::add($months[$month]['given'], $given);
            $months[$month]['closing'] = $balance;
            if ($type !== null && $type !== $kind && ! ($type === 'withdrawal' && $kind !== 'salary')) {
                continue;
            }
            $lines[] = ['date' => $date, 'type' => $kind, 'id' => $id, 'label' => $label, 'earned' => $earned, 'given' => $given, 'balance' => $balance];
        }

        $sum = fn (iterable $rows, \Closure $value): string => collect($rows)->reduce(fn (string $total, $row): string => Money::add($total, Money::toApiString($value($row))), '0.00');

        return [
            'lines' => $lines,
            'opening_balance' => $opening,
            'closing_balance' => $closing,
            'months' => array_values($months),
            // What is due and advanced today, whatever the dates chosen.
            'salary_outstanding' => $sum($records, fn (DriverSalaryRecord $r) => $r->outstanding_amount),
            'advance_unallocated' => Money::subtract($sum($advances, fn (DriverSalaryAdvance $a) => $a->amount), $sum($advances, fn (DriverSalaryAdvance $a) => $a->allocated_amount)),
            'balance' => $balance,
        ];
    }
}
