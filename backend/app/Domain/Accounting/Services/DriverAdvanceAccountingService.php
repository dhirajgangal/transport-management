<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\FinancialSourcePosting;
use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Trips\Enums\DriverAdvanceEventType;
use App\Domain\Trips\Models\DriverAdvanceSettlement;
use App\Domain\Trips\Models\DriverAdvanceSettlementEvent;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripAdvance;
use App\Domain\Trips\Models\TripExpense;
use App\Domain\Trips\Services\DriverAdvanceSettlementService;
use App\Models\User;
use App\Support\BusinessDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ADR-031 / B-11 — advance issuance and settlement journals.
 * Advances never hit P&L; only approved actual expenses do (once).
 */
final class DriverAdvanceAccountingService
{
    public function __construct(
        private readonly JournalPoster $poster,
        private readonly DriverAdvanceSettlementService $settlements,
        private readonly AuditLogger $auditLogger,
        private readonly JournalReversalService $reversals,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function postIssuance(int $companyId, int $advanceId, array $data, User $actor): TripAdvance
    {
        return DB::transaction(function () use ($companyId, $advanceId, $data, $actor) {
            /** @var TripAdvance $advance */
            $advance = TripAdvance::query()
                ->where('company_id', $companyId)
                ->whereKey($advanceId)
                ->lockForUpdate()
                ->firstOrFail();

            if (($advance->posting_status ?? 'unposted') === 'posted' || $advance->journal_entry_id !== null) {
                return $advance;
            }

            $paymentAccount = PaymentAccount::query()
                ->where('company_id', $companyId)
                ->whereKey($data['payment_account_id'] ?? $advance->payment_account_id)
                ->firstOrFail();

            $amount = Money::toApiString($advance->amount);
            $journal = $this->postTagged([
                'company_id' => $companyId,
                'accounting_date' => DateValue::toDateString($advance->advance_date) ?? BusinessDate::today(),
                'source_type' => 'trip_advance',
                'source_id' => (string) $advance->id,
                'purpose' => 'issue',
                'description' => 'Driver advance (સિલક) issuance',
                'lines' => [
                    [
                        'account_code' => '1200',
                        'debit' => $amount,
                        'credit' => null,
                        'driver_id' => $advance->driver_id,
                        'trip_id' => $advance->trip_id,
                    ],
                    [
                        'account_id' => $paymentAccount->gl_account_id,
                        'debit' => null,
                        'credit' => $amount,
                        'payment_account_id' => $paymentAccount->id,
                        'driver_id' => $advance->driver_id,
                        'trip_id' => $advance->trip_id,
                    ],
                ],
            ], $actor);

            $advance->payment_account_id = $paymentAccount->id;
            $advance->posting_status = 'posted';
            $advance->journal_entry_id = $journal->id;
            $advance->updated_by = $actor->id;
            $advance->save();

            $this->auditLogger->log('trip_advance.posted', $actor, $companyId, $advance);

            return $advance->fresh() ?? $advance;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function postSettlement(int $companyId, int $tripId, array $data, User $actor): DriverAdvanceSettlement
    {
        return DB::transaction(function () use ($companyId, $tripId, $data, $actor) {
            $trip = Trip::query()->where('company_id', $companyId)->whereKey($tripId)->lockForUpdate()->firstOrFail();
            if (TripExpense::query()->where('trip_id', $trip->id)->where('approval_status', TripExpense::PENDING)->exists()) {
                throw new AccountingException('Approve or reject every pending expense before posting the settlement.', 'expenses_pending_approval');
            }

            // Settlement clears the advance asset, so the money must first be in the books.
            if (TripAdvance::query()->where('trip_id', $trip->id)->whereNull('journal_entry_id')->exists()) {
                throw new AccountingException('Post every advance of this trip to the books before settling it.', 'advances_not_posted');
            }

            if (! empty($data['record_return']) && ! empty($data['return_amount'])) {
                $this->settlements->recordReturn($trip, [
                    'amount' => Money::normalize((string) $data['return_amount']),
                    'event_date' => $data['settlement_date'] ?? BusinessDate::today(),
                ], $actor);
            }

            $settlement = $this->settlements->recalculate($trip, $actor);
            $settlement = DriverAdvanceSettlement::query()->whereKey($settlement->id)->lockForUpdate()->firstOrFail();

            $utilized = Money::toApiString($settlement->utilized_amount);
            $reimbursement = Money::toApiString($settlement->reimbursement_payable_amount);
            $date = (string) ($data['settlement_date'] ?? BusinessDate::today());

            if (! Money::isZero($utilized) && $settlement->utilization_journal_entry_id === null) {
                $lines = $this->buildUtilizationLines($trip, $settlement, $utilized);
                $journal = $this->postTagged([
                    'company_id' => $companyId,
                    'accounting_date' => $date,
                    'source_type' => 'driver_advance_settlement',
                    'source_id' => (string) $settlement->id,
                    'purpose' => $this->purpose('utilization', $settlement),
                    'description' => 'Driver advance utilization against actual expenses',
                    'lines' => $lines,
                ], $actor);
                $settlement->utilization_journal_entry_id = $journal->id;
            }

            foreach ($this->unjournaledReturns($settlement) as $event) {
                $this->journalReturn($settlement, $event, $data['payment_account_id'] ?? null, $date, $actor);
            }

            if (! Money::isZero($reimbursement) && $settlement->reimbursement_accrual_journal_entry_id === null) {
                $journal = $this->postTagged([
                    'company_id' => $companyId,
                    'accounting_date' => $date,
                    'source_type' => 'driver_advance_settlement',
                    'source_id' => (string) $settlement->id,
                    'purpose' => $this->purpose('reimbursement_accrual', $settlement),
                    'description' => 'Driver reimbursement payable for expenses exceeding advance',
                    'lines' => [
                        [
                            'account_code' => '5400',
                            'debit' => $reimbursement,
                            'credit' => null,
                            'driver_id' => $settlement->driver_id,
                            'trip_id' => $trip->id,
                        ],
                        [
                            'account_code' => '2200',
                            'debit' => null,
                            'credit' => $reimbursement,
                            'driver_id' => $settlement->driver_id,
                            'trip_id' => $trip->id,
                        ],
                    ],
                ], $actor);
                $settlement->reimbursement_accrual_journal_entry_id = $journal->id;
            }

            $settlement->posting_status = 'posted';
            $settlement->updated_by = $actor->id;
            $settlement->save();

            return $settlement->fresh() ?? $settlement;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function payReimbursement(int $companyId, int $settlementId, array $data, User $actor): DriverAdvanceSettlementEvent
    {
        return DB::transaction(function () use ($companyId, $settlementId, $data, $actor) {
            /** @var DriverAdvanceSettlement $settlement */
            $settlement = DriverAdvanceSettlement::query()
                ->where('company_id', $companyId)
                ->whereKey($settlementId)
                ->lockForUpdate()
                ->firstOrFail();

            $amount = Money::normalize((string) $data['amount']);
            if ($settlement->posting_status !== 'posted') {
                throw new AccountingException('Post the settlement before paying the reimbursement.', 'settlement_not_posted');
            }
            if (Money::compare($amount, '0.00') !== 1 || Money::compare($amount, Money::toApiString($settlement->reimbursement_payable_amount)) === 1) {
                throw new AccountingException('Payment exceeds the reimbursement still payable.', 'reimbursement_exceeds');
            }
            $paymentAccount = PaymentAccount::query()
                ->where('company_id', $companyId)
                ->whereKey($data['payment_account_id'])
                ->firstOrFail();

            $this->postTagged([
                'company_id' => $companyId,
                'accounting_date' => (string) $data['payment_date'],
                'source_type' => 'driver_advance_settlement',
                'source_id' => (string) $settlement->id,
                'purpose' => 'reimbursement_pay_'.($data['client_uuid'] ?? (string) Str::uuid()),
                'description' => 'Driver reimbursement payment',
                'lines' => [
                    [
                        'account_code' => '2200',
                        'debit' => $amount,
                        'credit' => null,
                        'driver_id' => $settlement->driver_id,
                        'trip_id' => $settlement->trip_id,
                    ],
                    [
                        'account_id' => $paymentAccount->gl_account_id,
                        'debit' => null,
                        'credit' => $amount,
                        'payment_account_id' => $paymentAccount->id,
                        'driver_id' => $settlement->driver_id,
                    ],
                ],
            ], $actor);

            $event = DriverAdvanceSettlementEvent::query()->create([
                'company_id' => $companyId,
                'settlement_id' => $settlement->id,
                'event_type' => DriverAdvanceEventType::ReimbursementPaid,
                'amount' => $amount,
                'event_date' => $data['payment_date'],
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            $trip = Trip::query()->whereKey($settlement->trip_id)->firstOrFail();
            $this->settlements->recalculate($trip, $actor);

            return $event;
        });
    }

    /** A further unused-advance return on a settlement that is already posted. */
    public function postLaterReturn(Trip $trip, array $data, User $actor): DriverAdvanceSettlement
    {
        return $this->settlements->recordReturn($trip, $data, $actor, function (DriverAdvanceSettlementEvent $event) use ($data, $actor): void {
            $settlement = DriverAdvanceSettlement::query()->whereKey($event->settlement_id)->lockForUpdate()->firstOrFail();
            $this->journalReturn($settlement, $event, $data['payment_account_id'] ?? null, (string) $data['event_date'], $actor);
            $settlement->save();
        });
    }

    /**
     * Reverses every journal the settlement posted and reopens it. Money already paid to the driver
     * is a separate fact with no approved reversal rule, so such a settlement is refused.
     */
    public function reverseSettlement(int $companyId, int $settlementId, string $reason, ?string $date, User $actor): DriverAdvanceSettlement
    {
        return DB::transaction(function () use ($companyId, $settlementId, $reason, $date, $actor) {
            $found = DriverAdvanceSettlement::query()->where('company_id', $companyId)->whereKey($settlementId)->firstOrFail();
            // Same lock order as posting and returns: trip first.
            $trip = Trip::query()->whereKey($found->trip_id)->lockForUpdate()->firstOrFail();
            $settlement = DriverAdvanceSettlement::query()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            if ($settlement->posting_status !== 'posted') {
                throw new AccountingException('Only a posted settlement can be reversed.', 'settlement_not_posted');
            }
            $events = DriverAdvanceSettlementEvent::query()->where('settlement_id', $settlement->id)->get();
            if ($events->contains(fn (DriverAdvanceSettlementEvent $e) => $e->event_type === DriverAdvanceEventType::ReimbursementPaid)) {
                throw new AccountingException('A reimbursement has been paid. Reversing such a settlement is not yet supported.', 'reimbursement_already_paid');
            }

            $ids = collect([$settlement->utilization_journal_entry_id, $settlement->reimbursement_accrual_journal_entry_id, $settlement->return_journal_entry_id])
                ->merge($events->pluck('journal_entry_id'))->filter()->unique();
            foreach (JournalEntry::query()->where('company_id', $companyId)->whereKey($ids->all())->get() as $journal) {
                if ($journal->reversed_by_journal_entry_id === null) {
                    $this->reversals->reverse($journal, $reason, $actor, $date);
                }
            }

            DriverAdvanceSettlementEvent::query()->where('settlement_id', $settlement->id)->update(['journal_entry_id' => null]);
            TripExpense::query()->where('advance_settlement_id', $settlement->id)->lockForUpdate()->get()
                ->each(function (TripExpense $expense): void {
                    // 'posted' without its own journal was set by the settlement just reversed.
                    if ($expense->journal_entry_id === null && $expense->posting_status === 'posted') {
                        $expense->posting_status = 'unposted';
                    }
                    $expense->settled_against_advance = false;
                    $expense->advance_settlement_id = null;
                    $expense->save();
                });

            $settlement->forceFill([
                'utilization_journal_entry_id' => null,
                'return_journal_entry_id' => null,
                'reimbursement_accrual_journal_entry_id' => null,
                'posting_status' => 'unposted',
                'posting_revision' => (int) $settlement->posting_revision + 1,
                'updated_by' => $actor->id,
            ])->save();
            $this->auditLogger->log('driver_advance_settlement.reversed', $actor, $companyId, $settlement, ['reason' => $reason]);

            return $this->settlements->recalculate($trip, $actor);
        });
    }

    /** Journals are unique per source and purpose, so a repost after reversal needs its own. */
    private function purpose(string $name, DriverAdvanceSettlement $settlement): string
    {
        return (int) $settlement->posting_revision > 0 ? $name.'_r'.$settlement->posting_revision : $name;
    }

    /** @return iterable<DriverAdvanceSettlementEvent> */
    private function unjournaledReturns(DriverAdvanceSettlement $settlement): iterable
    {
        $query = DriverAdvanceSettlementEvent::query()->where('settlement_id', $settlement->id)
            ->where('event_type', DriverAdvanceEventType::AdvanceReturned->value)
            ->whereNull('journal_entry_id')->orderBy('id');

        // Before returns had their own journals, one journal covered every return made until then.
        $legacy = FinancialSourcePosting::query()->where('company_id', $settlement->company_id)
            ->where('source_type', 'driver_advance_settlement')->where('source_id', (string) $settlement->id)
            ->where('purpose', 'return')->first();
        if ($legacy !== null && (int) $settlement->posting_revision === 0) {
            $query->where('created_at', '>', $legacy->created_at);
        }

        return $query->get();
    }

    private function journalReturn(DriverAdvanceSettlement $settlement, DriverAdvanceSettlementEvent $event, mixed $accountId, string $date, User $actor): void
    {
        $accountId = $event->payment_account_id ?? $accountId;
        if (empty($accountId)) {
            throw new AccountingException('Choose the account that received the returned money.', 'payment_account_required');
        }
        $paymentAccount = PaymentAccount::query()->where('company_id', $settlement->company_id)->whereKey($accountId)->firstOrFail();
        $amount = Money::toApiString($event->amount);
        $line = ['driver_id' => $settlement->driver_id, 'trip_id' => $settlement->trip_id];

        $journal = $this->postTagged([
            'company_id' => (int) $settlement->company_id,
            'accounting_date' => $date,
            'source_type' => 'driver_advance_return',
            'source_id' => (string) $event->id,
            'purpose' => $this->purpose('return', $settlement),
            'description' => 'Unused driver advance returned',
            'lines' => [
                ['account_id' => $paymentAccount->gl_account_id, 'debit' => $amount, 'credit' => null, 'payment_account_id' => $paymentAccount->id] + $line,
                ['account_code' => '1200', 'debit' => null, 'credit' => $amount] + $line,
            ],
        ], $actor);

        DriverAdvanceSettlementEvent::query()->whereKey($event->id)->update(['journal_entry_id' => $journal->id, 'payment_account_id' => $paymentAccount->id]);
        $settlement->return_journal_entry_id = $journal->id;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildUtilizationLines(Trip $trip, DriverAdvanceSettlement $settlement, string $utilized): array
    {
        $expenses = TripExpense::query()->approved()
            ->where('trip_id', $trip->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $remaining = $utilized;
        $newExpense = '0.00';
        $alreadyPosted = '0.00';

        foreach ($expenses as $expense) {
            if (Money::isZero($remaining)) {
                break;
            }
            $expAmt = Money::toApiString($expense->amount);
            $take = Money::compare($expAmt, $remaining) === 1 ? $remaining : $expAmt;
            $alreadyRecognized = $expense->journal_entry_id !== null
                || in_array((string) ($expense->posting_status ?? ''), ['posted', 'posted_via_fastag'], true);

            if ($alreadyRecognized) {
                $alreadyPosted = Money::add($alreadyPosted, $take);
                $expense->settled_against_advance = true;
                $expense->advance_settlement_id = $settlement->id;
                $expense->save();
            } else {
                $newExpense = Money::add($newExpense, $take);
                $expense->posting_status = 'posted';
                $expense->settled_against_advance = true;
                $expense->advance_settlement_id = $settlement->id;
                $expense->save();
            }
            $remaining = Money::subtract($remaining, $take);
        }

        $lines = [];
        if (! Money::isZero($newExpense)) {
            $lines[] = [
                'account_code' => '5400',
                'debit' => $newExpense,
                'credit' => null,
                'driver_id' => $settlement->driver_id,
                'trip_id' => $trip->id,
            ];
            $lines[] = [
                'account_code' => '1200',
                'debit' => null,
                'credit' => $newExpense,
                'driver_id' => $settlement->driver_id,
                'trip_id' => $trip->id,
            ];
        }
        if (! Money::isZero($alreadyPosted)) {
            $lines[] = [
                'account_code' => '2600',
                'debit' => $alreadyPosted,
                'credit' => null,
                'driver_id' => $settlement->driver_id,
                'trip_id' => $trip->id,
                'description' => 'Reclass already-posted expense against advance',
            ];
            $lines[] = [
                'account_code' => '1200',
                'debit' => null,
                'credit' => $alreadyPosted,
                'driver_id' => $settlement->driver_id,
                'trip_id' => $trip->id,
            ];
        }

        if ($lines === []) {
            throw new AccountingException('No eligible expenses for advance utilization posting.', 'advance_utilization_empty');
        }

        return $lines;
    }

    /**
     * Trip-specific lines carry the trip's vehicle, so vehicle books see the cost where it was
     * incurred. Only new journals are affected; posted history is never rewritten.
     *
     * @param  array<string, mixed>  $payload
     */
    private function postTagged(array $payload, User $actor): JournalEntry
    {
        $tripIds = array_values(array_filter(array_column($payload['lines'], 'trip_id')));
        $vehicles = Trip::query()->where('company_id', $payload['company_id'])->whereKey($tripIds)->pluck('vehicle_id', 'id');
        $payload['lines'] = array_map(
            fn (array $line): array => isset($vehicles[$line['trip_id'] ?? 0]) ? $line + ['vehicle_id' => (int) $vehicles[$line['trip_id']]] : $line,
            $payload['lines'],
        );

        return $this->poster->post($payload, $actor);
    }
}
