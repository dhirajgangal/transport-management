<?php

namespace App\Domain\Trips\Services;

use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Trips\Enums\AdvanceKind;
use App\Domain\Trips\Enums\DriverAdvanceEventType;
use App\Domain\Trips\Enums\DriverAdvanceSettlementStatus;
use App\Domain\Trips\Models\DriverAdvanceSettlement;
use App\Domain\Trips\Models\DriverAdvanceSettlementEvent;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripAdvance;
use App\Domain\Trips\Models\TripExpense;
use App\Models\User;
use App\Support\BusinessDate;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Operational driver-advance settlement (સિલક) — no journal posting (ADR-031 / Phase 3.1B).
 */
final class DriverAdvanceSettlementService
{
    /**
     * @return array<string, mixed>
     */
    public function preview(Trip $trip): array
    {
        $settlement = $this->recalculate($trip);
        $status = $settlement->status instanceof DriverAdvanceSettlementStatus
            ? $settlement->status->value
            : (string) $settlement->status;

        /** @var list<array{id: int, event_type: string, amount: string, event_date: string|null, notes: string|null}> $events */
        $events = [];
        foreach ($settlement->events()->orderBy('id')->get() as $event) {
            /** @var DriverAdvanceSettlementEvent $event */
            $eventType = $event->event_type instanceof DriverAdvanceEventType
                ? $event->event_type->value
                : (string) $event->event_type;
            $events[] = [
                'id' => (int) $event->id,
                'event_type' => $eventType,
                'amount' => Money::toApiString($event->amount),
                'event_date' => DateValue::toDateString($event->event_date),
                'notes' => $event->notes,
            ];
        }

        return [
            'trip_id' => $trip->id,
            'settlement_id' => $settlement->id,
            'status' => $status,
            'total_advance_amount' => Money::toApiString($settlement->total_advance_amount),
            'total_actual_expense_amount' => Money::toApiString($settlement->total_actual_expense_amount),
            'utilized_amount' => Money::toApiString($settlement->utilized_amount),
            'returned_amount' => Money::toApiString($settlement->returned_amount),
            'reimbursement_payable_amount' => Money::toApiString($settlement->reimbursement_payable_amount),
            'outstanding_amount' => Money::toApiString($settlement->outstanding_amount),
            'missing_settlement_evidence' => (bool) $settlement->missing_settlement_evidence,
            'accounting_note' => 'Only actual expenses reduce profit; advances are assets until settled. Journals deferred to Phase 4.',
            'events' => $events,
            'pending_expense_amount' => $this->expenseTotal($trip, TripExpense::PENDING),
            'rejected_expense_amount' => $this->expenseTotal($trip, TripExpense::REJECTED),
            'unused_advance_amount' => $this->unusedAdvance($settlement),
            'posting_status' => (string) ($settlement->posting_status ?: 'unposted'),
        ];
    }

    private function expenseTotal(Trip $trip, string $status): string
    {
        return Money::toApiString(TripExpense::query()->where('trip_id', $trip->id)->where('approval_status', $status)->sum('amount'));
    }

    /** Advance not covered by approved expenses and not yet handed back. */
    public function unusedAdvance(DriverAdvanceSettlement $settlement): string
    {
        $unused = Money::subtract(
            Money::subtract(Money::toApiString($settlement->total_advance_amount), Money::toApiString($settlement->utilized_amount)),
            Money::toApiString($settlement->returned_amount),
        );

        return Money::compare($unused, '0.00') === 1 ? $unused : '0.00';
    }

    public function isPosted(int $tripId): bool
    {
        return DriverAdvanceSettlement::query()->where('trip_id', $tripId)->where('posting_status', 'posted')->exists();
    }

    public function recalculate(Trip $trip, ?User $actor = null): DriverAdvanceSettlement
    {
        return DB::transaction(function () use ($trip, $actor) {
            $settlement = DriverAdvanceSettlement::query()->firstOrCreate(
                [
                    'company_id' => $trip->company_id,
                    'trip_id' => $trip->id,
                ],
                [
                    'driver_id' => $trip->driver_id,
                    'status' => DriverAdvanceSettlementStatus::Open->value,
                    'created_by' => $actor?->id,
                    'updated_by' => $actor?->id,
                ],
            );

            $locked = DriverAdvanceSettlement::query()->whereKey($settlement->id)->lockForUpdate()->firstOrFail();

            $totalAdvance = TripAdvance::query()->where('trip_id', $trip->id)->sum('amount');
            $totalExpenses = TripExpense::query()->approved()->where('trip_id', $trip->id)->sum('amount');
            $returned = DriverAdvanceSettlementEvent::query()
                ->where('settlement_id', $locked->id)
                ->where('event_type', DriverAdvanceEventType::AdvanceReturned->value)
                ->sum('amount');
            $reimbursementPaid = DriverAdvanceSettlementEvent::query()
                ->where('settlement_id', $locked->id)
                ->where('event_type', DriverAdvanceEventType::ReimbursementPaid->value)
                ->sum('amount');

            $advance = Money::toApiString($totalAdvance);
            $expenses = Money::toApiString($totalExpenses);
            $returnedAmount = Money::toApiString($returned);

            // Utilization cannot exceed advance; excess expenses become reimbursement payable.
            $utilized = Money::toApiString(min((float) $advance, (float) $expenses));
            $reimbursementPayable = (float) $expenses > (float) $advance
                ? Money::subtract($expenses, $advance)
                : '0.00';
            $reimbursementPayable = Money::subtract(
                $reimbursementPayable,
                Money::toApiString($reimbursementPaid),
            );
            if ((float) $reimbursementPayable < 0) {
                $reimbursementPayable = '0.00';
            }

            $unused = Money::subtract($advance, $utilized);
            $outstanding = Money::subtract($unused, $returnedAmount);
            if ((float) $outstanding < 0) {
                $outstanding = '0.00';
            }
            $outstanding = Money::add($outstanding, $reimbursementPayable);

            $status = DriverAdvanceSettlementStatus::Open;
            if ((float) $outstanding === 0.0 && ((float) $advance > 0 || (float) $expenses > 0)) {
                $status = DriverAdvanceSettlementStatus::Settled;
            } elseif ((float) $returned > 0 || (float) $reimbursementPaid > 0 || (float) $utilized > 0) {
                $status = DriverAdvanceSettlementStatus::Partial;
            }

            $locked->fill([
                'driver_id' => $trip->driver_id,
                'total_advance_amount' => $advance,
                'total_actual_expense_amount' => $expenses,
                'utilized_amount' => $utilized,
                'returned_amount' => $returnedAmount,
                'reimbursement_payable_amount' => $reimbursementPayable,
                'outstanding_amount' => $outstanding,
                'status' => $status,
                'missing_settlement_evidence' => (float) $advance > 0 && (float) $expenses === 0.0 && $status !== DriverAdvanceSettlementStatus::Settled,
                'updated_by' => $actor?->id,
                'settled_at' => $status === DriverAdvanceSettlementStatus::Settled ? now() : null,
                'settled_by' => $status === DriverAdvanceSettlementStatus::Settled ? $actor?->id : null,
            ])->save();

            return $locked->fresh(['events']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordReturn(Trip $trip, array $data, User $actor, ?callable $afterRecord = null): DriverAdvanceSettlement
    {
        $amount = Money::normalize((string) $data['amount']);
        if ((float) $amount <= 0) {
            throw new InvalidArgumentException('Return amount must be positive.');
        }

        return DB::transaction(function () use ($trip, $data, $actor, $amount, $afterRecord) {
            // Serialises returns for the trip, so two requests cannot both take the same unused money.
            Trip::query()->whereKey($trip->id)->lockForUpdate()->firstOrFail();
            $settlement = $this->recalculate($trip, $actor);
            if (Money::compare($amount, $this->unusedAdvance($settlement)) === 1) {
                throw new InvalidArgumentException('Return amount exceeds the unused advance.');
            }
            $event = DriverAdvanceSettlementEvent::query()->create([
                'company_id' => $trip->company_id,
                'settlement_id' => $settlement->id,
                'event_type' => DriverAdvanceEventType::AdvanceReturned->value,
                'amount' => $amount,
                'payment_account_id' => $data['payment_account_id'] ?? null,
                'payment_mode' => $data['payment_mode'] ?? null,
                'event_date' => $data['event_date'],
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);
            // A return recorded after posting is journaled in the same transaction.
            if ($afterRecord !== null) {
                $afterRecord($event);
            }

            return $this->recalculate($trip, $actor);
        });
    }

    public function recordAdvanceEvent(TripAdvance $advance, User $actor): void
    {
        $trip = Trip::query()->findOrFail($advance->trip_id);
        $settlement = $this->recalculate($trip, $actor);

        $type = ($advance->advance_kind ?? AdvanceKind::Initial) === AdvanceKind::Additional
            ? DriverAdvanceEventType::AdvanceAdditional
            : DriverAdvanceEventType::AdvanceIssued;

        $exists = DriverAdvanceSettlementEvent::query()
            ->where('trip_advance_id', $advance->id)
            ->exists();

        if (! $exists) {
            DriverAdvanceSettlementEvent::query()->create([
                'company_id' => $trip->company_id,
                'settlement_id' => $settlement->id,
                'event_type' => $type->value,
                'amount' => Money::toApiString($advance->amount),
                'payment_mode' => $advance->payment_mode?->value,
                'event_date' => DateValue::toDateString($advance->advance_date) ?? BusinessDate::today(),
                'trip_advance_id' => $advance->id,
                'notes' => $advance->notes,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);
        }

        $this->recalculate($trip, $actor);
    }
}
