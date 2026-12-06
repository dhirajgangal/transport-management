<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\RecognitionStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Receivable;
use App\Domain\Accounting\Support\CreditTerms;
use App\Domain\Parties\Models\Party;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Trips\Enums\TripStatus;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripLoad;
use App\Models\User;
use App\Support\BusinessDate;
use Illuminate\Support\Facades\DB;

/**
 * Load-wise freight receivables. Automatic recognition stays DISABLED (DR-A05/A06).
 * Explicit recognizeLoad() is for authorized fixtures / controlled posting only.
 */
final class FreightReceivableService
{
    public function __construct(
        private readonly JournalPoster $poster,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Production auto path — always blocked until DR-A05/A06 approved.
     */
    public function attemptAutomaticRecognition(TripLoad $load): never
    {
        throw new AccountingException(
            'Automatic freight recognition is disabled until DR-A05/A06 revenue recognition policy is approved.',
            'freight_recognition_policy_blocked',
            422,
        );
    }

    /**
     * Explicit synthetic/authorized recognition of one load (never parent trip freight).
     */
    public function recognizeLoad(TripLoad $load, User $actor, ?string $accountingDate = null, ?string $dueDate = null): Receivable
    {
        return DB::transaction(function () use ($load, $actor, $accountingDate, $dueDate) {
            $locked = TripLoad::query()->whereKey($load->id)->lockForUpdate()->firstOrFail();
            $trip = Trip::query()->whereKey($locked->trip_id)->lockForUpdate()->firstOrFail();

            if ($locked->is_empty_travel) {
                throw new AccountingException('Empty travel segments cannot create receivables.', 'empty_travel_no_receivable', 422);
            }
            if (! $locked->freight_amount_is_set) {
                throw new AccountingException('Missing freight amount cannot be recognized as receivable.', 'missing_freight_no_receivable', 422);
            }
            if (in_array($trip->status, [TripStatus::Draft, TripStatus::Cancelled], true)) {
                throw new AccountingException('Cannot recognize freight on draft or cancelled trips.', 'trip_not_eligible', 422);
            }
            if ($locked->party_id === null) {
                throw new AccountingException('Load requires a party to recognize receivable.', 'party_required', 422);
            }

            $existing = Receivable::query()
                ->where('company_id', $locked->company_id)
                ->where('trip_load_id', $locked->id)
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                return $existing;
            }

            $amount = Money::toApiString($locked->freight_amount ?? '0');
            if (! Money::isPositive($amount)) {
                throw new AccountingException('Freight amount must be positive to recognize.', 'invalid_freight_amount', 422);
            }

            // Guard: never also post parent trip freight as income.
            $this->poster->assertFreightSourceExclusivity([
                'trip_load_freight:'.$locked->id,
            ]);

            $date = $accountingDate ?? ($trip->accounting_date?->toDateString() ?? BusinessDate::today());

            $journal = $this->poster->post([
                'company_id' => (int) $locked->company_id,
                'accounting_date' => $date,
                'source_type' => 'trip_load_freight',
                'source_id' => (string) $locked->id,
                'purpose' => 'recognize',
                'description' => 'Freight receivable load #'.$locked->sequence,
                'lines' => [
                    [
                        'account_code' => '1100',
                        'debit' => $amount,
                        'party_id' => $locked->party_id,
                        'trip_id' => $trip->id,
                        'trip_load_id' => $locked->id,
                        'vehicle_id' => $trip->vehicle_id,
                    ],
                    [
                        'account_code' => '4000',
                        'credit' => $amount,
                        'party_id' => $locked->party_id,
                        'trip_id' => $trip->id,
                        'trip_load_id' => $locked->id,
                        'vehicle_id' => $trip->vehicle_id,
                    ],
                ],
            ], $actor);

            $receivable = Receivable::query()->create([
                'company_id' => $locked->company_id,
                'party_id' => $locked->party_id,
                'trip_id' => $trip->id,
                'trip_load_id' => $locked->id,
                'vehicle_id' => $trip->vehicle_id,
                'freight_amount' => $amount,
                'recognized_amount' => $amount,
                'allocated_amount' => '0.00',
                'outstanding_amount' => $amount,
                'accounting_date' => $date,
                'due_date' => $dueDate ?? CreditTerms::dueDate($date, Party::query()->whereKey($locked->party_id)->value('payment_terms_days')),
                'recognition_status' => RecognitionStatus::Recognized,
                'source_type' => 'trip_load_freight',
                'source_id' => (string) $locked->id,
                'journal_entry_id' => $journal->id,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->auditLogger->log('receivable.recognized', $actor, (int) $locked->company_id, $receivable);

            return $receivable;
        });
    }
}
