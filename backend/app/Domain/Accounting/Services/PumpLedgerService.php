<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\DocumentStatus;
use App\Domain\Accounting\Models\Payable;
use App\Domain\Accounting\Models\PumpPayment;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;

final class PumpLedgerService
{
    /**
     * @param  array{from?: string|null, to?: string|null, vehicle_id?: int|null}  $filters
     * @return array<string, mixed>
     */
    public function statement(int $companyId, int $fuelPumpId, array $filters = []): array
    {
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;

        $purchases = Payable::query()
            ->where('company_id', $companyId)
            ->where('fuel_pump_id', $fuelPumpId)
            ->when($from, fn ($q) => $q->whereDate('accounting_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('accounting_date', '<=', $to))
            ->when(! empty($filters['vehicle_id']), fn ($q) => $q->where('vehicle_id', $filters['vehicle_id']))
            ->orderBy('accounting_date')
            ->orderBy('id')
            ->get();

        $payments = PumpPayment::query()
            ->where('company_id', $companyId)
            ->where('fuel_pump_id', $fuelPumpId)
            ->where('status', DocumentStatus::Posted)
            ->when($from, fn ($q) => $q->whereDate('payment_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('payment_date', '<=', $to))
            ->orderBy('payment_date')
            ->orderBy('id')
            ->get();

        $lines = [];
        $totalPurchases = '0.00';
        $creditPurchases = '0.00';

        foreach ($purchases as $row) {
            $amt = Money::toApiString($row->amount);
            $isDieselPurchase = in_array($row->payable_type, ['diesel_credit', 'diesel_cash'], true);
            if ($isDieselPurchase) {
                $totalPurchases = Money::add($totalPurchases, $amt);
                if ($row->affects_payable) {
                    $creditPurchases = Money::add($creditPurchases, $amt);
                }
            }
            $lines[] = [
                'date' => DateValue::toDateString($row->accounting_date),
                'type' => $row->payable_type,
                'payment_mode' => $row->payment_mode,
                'affects_payable' => (bool) $row->affects_payable,
                'reference' => 'PAYABLE-'.$row->id,
                'sequence' => [(int) $row->journal_entry_id, (int) $row->id],
                'vehicle_id' => $row->vehicle_id,
                'debit' => '0.00',
                'credit' => $row->affects_payable ? $amt : '0.00',
                'purchase_amount' => $isDieselPurchase ? $amt : '0.00',
            ];
        }

        foreach ($payments as $row) {
            $lines[] = [
                'date' => DateValue::toDateString($row->payment_date),
                'type' => 'pump_payment',
                'payment_mode' => $row->payment_method,
                'affects_payable' => true,
                'reference' => 'PPAY-'.$row->id,
                'sequence' => [(int) $row->journal_entry_id, (int) $row->id],
                'vehicle_id' => null,
                'debit' => Money::toApiString($row->amount),
                'credit' => '0.00',
                'purchase_amount' => '0.00',
            ];
        }

        // Same-day lines follow the order they were posted, never the reference text.
        usort($lines, fn (array $a, array $b): int => [$a['date'], ...$a['sequence']] <=> [$b['date'], ...$b['sequence']]);

        $running = '0.00';
        foreach ($lines as &$line) {
            $running = Money::add($running, Money::subtract($line['credit'], $line['debit']));
            $line['running_payable_balance'] = $running;
            unset($line['sequence']);
        }
        unset($line);

        $outstanding = Payable::query()
            ->where('company_id', $companyId)
            ->where('fuel_pump_id', $fuelPumpId)
            ->where('affects_payable', true)
            ->sum('outstanding_amount');

        return [
            'fuel_pump_id' => $fuelPumpId,
            'lines' => $lines,
            'total_diesel_purchases' => $totalPurchases,
            'credit_diesel_purchases' => $creditPurchases,
            'outstanding_payable' => Money::toApiString($outstanding),
            'closing_payable_balance' => $running,
        ];
    }
}
