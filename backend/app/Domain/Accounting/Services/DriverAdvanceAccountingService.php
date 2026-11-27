<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Exceptions\AccountingException;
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
            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => DateValue::toDateString($advance->advance_date) ?? now()->toDateString(),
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
            $trip = Trip::query()->where('company_id', $companyId)->whereKey($tripId)->firstOrFail();

            if (! empty($data['record_return']) && ! empty($data['return_amount'])) {
                $this->settlements->recordReturn($trip, [
                    'amount' => Money::normalize((string) $data['return_amount']),
                    'event_date' => $data['settlement_date'] ?? now()->toDateString(),
                ], $actor);
            }

            $settlement = $this->settlements->recalculate($trip, $actor);
            $settlement = DriverAdvanceSettlement::query()->whereKey($settlement->id)->lockForUpdate()->firstOrFail();

            $utilized = Money::toApiString($settlement->utilized_amount);
            $returned = Money::toApiString($settlement->returned_amount);
            $reimbursement = Money::toApiString($settlement->reimbursement_payable_amount);
            $date = (string) ($data['settlement_date'] ?? now()->toDateString());

            if (! Money::isZero($utilized) && $settlement->utilization_journal_entry_id === null) {
                $lines = $this->buildUtilizationLines($trip, $settlement, $utilized);
                $journal = $this->poster->post([
                    'company_id' => $companyId,
                    'accounting_date' => $date,
                    'source_type' => 'driver_advance_settlement',
                    'source_id' => (string) $settlement->id,
                    'purpose' => 'utilization',
                    'description' => 'Driver advance utilization against actual expenses',
                    'lines' => $lines,
                ], $actor);
                $settlement->utilization_journal_entry_id = $journal->id;
            }

            if (! Money::isZero($returned) && $settlement->return_journal_entry_id === null) {
                $paymentAccount = PaymentAccount::query()
                    ->where('company_id', $companyId)
                    ->whereKey($data['payment_account_id'])
                    ->firstOrFail();

                $journal = $this->poster->post([
                    'company_id' => $companyId,
                    'accounting_date' => $date,
                    'source_type' => 'driver_advance_settlement',
                    'source_id' => (string) $settlement->id,
                    'purpose' => 'return',
                    'description' => 'Unused driver advance returned',
                    'lines' => [
                        [
                            'account_id' => $paymentAccount->gl_account_id,
                            'debit' => $returned,
                            'credit' => null,
                            'payment_account_id' => $paymentAccount->id,
                            'driver_id' => $settlement->driver_id,
                            'trip_id' => $trip->id,
                        ],
                        [
                            'account_code' => '1200',
                            'debit' => null,
                            'credit' => $returned,
                            'driver_id' => $settlement->driver_id,
                            'trip_id' => $trip->id,
                        ],
                    ],
                ], $actor);
                $settlement->return_journal_entry_id = $journal->id;
            }

            if (! Money::isZero($reimbursement) && $settlement->reimbursement_accrual_journal_entry_id === null) {
                $journal = $this->poster->post([
                    'company_id' => $companyId,
                    'accounting_date' => $date,
                    'source_type' => 'driver_advance_settlement',
                    'source_id' => (string) $settlement->id,
                    'purpose' => 'reimbursement_accrual',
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
            $paymentAccount = PaymentAccount::query()
                ->where('company_id', $companyId)
                ->whereKey($data['payment_account_id'])
                ->firstOrFail();

            $this->poster->post([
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

    /**
     * @return list<array<string, mixed>>
     */
    private function buildUtilizationLines(Trip $trip, DriverAdvanceSettlement $settlement, string $utilized): array
    {
        $expenses = TripExpense::query()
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
}
