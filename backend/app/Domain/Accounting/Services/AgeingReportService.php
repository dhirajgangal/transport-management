<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\DocumentStatus;
use App\Domain\Accounting\Enums\RecognitionStatus;
use App\Domain\Accounting\Models\PartyReceipt;
use App\Domain\Accounting\Models\Payable;
use App\Domain\Accounting\Models\PumpPayment;
use App\Domain\Accounting\Models\Receivable;
use App\Domain\Accounting\Support\CreditTerms;
use App\Domain\Fuel\Models\FuelPump;
use App\Domain\Parties\Models\Party;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;

final class AgeingReportService
{
    /**
     * @return array<string, mixed>
     */
    public function receivables(int $companyId, ?string $asOf = null): array
    {
        $asOfDate = CarbonImmutable::parse($asOf ?? BusinessDate::today($companyId))->toDateString();
        $rows = Receivable::query()
            ->where('company_id', $companyId)
            ->where('recognition_status', RecognitionStatus::Recognized)
            ->where('outstanding_amount', '>', 0)
            ->orderBy('party_id')
            ->get();

        $names = Party::withTrashed()->where('company_id', $companyId)->whereIn('id', $rows->pluck('party_id'))->pluck('name', 'id');
        $items = [];
        $total = '0.00';
        $overdue = '0.00';
        foreach ($rows as $row) {
            $outstanding = Money::toApiString($row->outstanding_amount);
            $total = Money::add($total, $outstanding);
            $due = DateValue::toDateString($row->due_date);
            $bucket = 'missing_due_date';
            if ($due !== null) {
                $days = CarbonImmutable::parse($due)->diffInDays(CarbonImmutable::parse($asOfDate), false);
                $bucket = $days <= 0 ? 'current' : ($days <= 30 ? '1_30' : ($days <= 60 ? '31_60' : '61_plus'));
            }
            $late = CreditTerms::daysOverdue($due, $asOfDate);
            if ($late > 0) {
                $overdue = Money::add($overdue, $outstanding);
            }
            $items[] = [
                'days_overdue' => $late,
                'receivable_id' => $row->id,
                'party_id' => $row->party_id,
                'party_name' => $names[$row->party_id] ?? null,
                'accounting_date' => DateValue::toDateString($row->accounting_date),
                'trip_load_id' => $row->trip_load_id,
                'outstanding_amount' => $outstanding,
                'due_date' => $due,
                'ageing_bucket' => $bucket,
            ];
        }

        return [
            'as_of' => $asOfDate,
            'total_outstanding' => $total,
            'overdue_total' => $overdue,
            'items' => $items,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payables(int $companyId, ?string $asOf = null): array
    {
        $asOfDate = $asOf ?? BusinessDate::today($companyId);
        $rows = Payable::query()
            ->where('company_id', $companyId)
            ->where('affects_payable', true)
            ->where('outstanding_amount', '>', 0)
            ->orderBy('fuel_pump_id')
            ->get();

        $names = FuelPump::withTrashed()->where('company_id', $companyId)->whereIn('id', $rows->pluck('fuel_pump_id'))->pluck('name', 'id');
        $items = [];
        $total = '0.00';
        foreach ($rows as $row) {
            $outstanding = Money::toApiString($row->outstanding_amount);
            $total = Money::add($total, $outstanding);
            $items[] = [
                'fuel_pump_name' => $names[$row->fuel_pump_id] ?? null,
                'payable_id' => $row->id,
                'fuel_pump_id' => $row->fuel_pump_id,
                'outstanding_amount' => $outstanding,
                'accounting_date' => DateValue::toDateString($row->accounting_date),
                'ageing_bucket' => 'missing_due_date',
            ];
        }

        return [
            'as_of' => $asOfDate,
            'total_outstanding' => $total,
            'items' => $items,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function unallocated(int $companyId): array
    {
        $receipts = PartyReceipt::query()
            ->where('company_id', $companyId)
            ->where('status', DocumentStatus::Posted)
            ->where('unallocated_amount', '>', 0)
            ->get()
            ->map(fn (PartyReceipt $r): array => [
                'type' => 'party_receipt',
                'id' => $r->id,
                'party_id' => $r->party_id,
                'party_name' => Party::withTrashed()->where('company_id', $companyId)->whereKey($r->party_id)->value('name'),
                'date' => DateValue::toDateString($r->receipt_date),
                'unallocated_amount' => Money::toApiString($r->unallocated_amount),
            ]);

        $payments = PumpPayment::query()
            ->where('company_id', $companyId)
            ->where('status', DocumentStatus::Posted)
            ->where('unallocated_amount', '>', 0)
            ->get()
            ->map(fn (PumpPayment $p): array => [
                'type' => 'pump_payment',
                'id' => $p->id,
                'fuel_pump_id' => $p->fuel_pump_id,
                'fuel_pump_name' => FuelPump::withTrashed()->where('company_id', $companyId)->whereKey($p->fuel_pump_id)->value('name'),
                'date' => DateValue::toDateString($p->payment_date),
                'unallocated_amount' => Money::toApiString($p->unallocated_amount),
            ]);

        return [
            'party_receipts' => $receipts,
            'pump_payments' => $payments,
        ];
    }
}
