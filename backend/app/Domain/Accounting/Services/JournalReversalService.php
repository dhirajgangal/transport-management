<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\JournalEntryStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class JournalReversalService
{
    public function __construct(
        private readonly JournalPoster $poster,
        private readonly AccountingPeriodService $periods,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function reverse(JournalEntry $original, string $reason, User $actor, ?string $accountingDate = null): JournalEntry
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new AccountingException('Reversal reason is required.', 'reversal_reason_required', 422);
        }

        return DB::transaction(function () use ($original, $reason, $actor, $accountingDate) {
            $locked = JournalEntry::query()
                ->whereKey($original->id)
                ->lockForUpdate()
                ->with('lines')
                ->firstOrFail();

            if ($locked->company_id !== $original->company_id) {
                throw new AccountingException('Cross-company reversal denied.', 'cross_company_reversal', 403);
            }

            if ($locked->status === JournalEntryStatus::Reversed || $locked->reversed_by_journal_entry_id !== null) {
                throw new AccountingException('Journal already reversed.', 'already_reversed', 422);
            }

            if ($locked->status !== JournalEntryStatus::Posted) {
                throw new AccountingException('Only posted journals can be reversed.', 'invalid_reversal_status', 422);
            }

            $date = $accountingDate ?? DateValue::toDateString($locked->accounting_date);
            if ($date === null) {
                throw new AccountingException('Original journal is missing accounting_date.', 'invalid_accounting_date', 422);
            }
            $this->periods->assertWritableForDate((int) $locked->company_id, $date);

            $lines = [];
            foreach ($locked->lines as $line) {
                $lines[] = [
                    'account_id' => $line->account_id,
                    'debit' => Money::isPositive(Money::toApiString($line->credit))
                        ? Money::toApiString($line->credit)
                        : null,
                    'credit' => Money::isPositive(Money::toApiString($line->debit))
                        ? Money::toApiString($line->debit)
                        : null,
                    'description' => 'Reversal of '.$locked->journal_number.': '.($line->description ?? ''),
                    'vehicle_id' => $line->vehicle_id,
                    'vehicle_group_id' => $line->vehicle_group_id,
                    'party_id' => $line->party_id,
                    'fuel_pump_id' => $line->fuel_pump_id,
                    'driver_id' => $line->driver_id,
                    'partner_id' => $line->partner_id,
                    'trip_id' => $line->trip_id,
                    'trip_load_id' => $line->trip_load_id,
                    'payment_account_id' => $line->payment_account_id,
                ];
            }

            $reversal = $this->poster->post([
                'company_id' => (int) $locked->company_id,
                'accounting_date' => $date,
                'source_type' => 'journal_reversal',
                'source_id' => (string) $locked->id,
                'purpose' => 'reverse',
                'description' => 'Reversal of '.$locked->journal_number.': '.$reason,
                'lines' => $lines,
            ], $actor);

            $reversal->reverses_journal_entry_id = $locked->id;
            $reversal->reversal_reason = $reason;
            $reversal->save();

            $locked->forceFill([
                'status' => JournalEntryStatus::Reversed,
                'reversed_by_journal_entry_id' => $reversal->id,
                'reversal_reason' => $reason,
            ])->save();

            // Original totals/lines must remain unchanged (immutability).
            $this->auditLogger->log('journal.reversed', $actor, (int) $locked->company_id, $reversal, [
                'original_journal_id' => $locked->id,
                'reason' => $reason,
            ]);

            return $reversal->load('lines');
        });
    }
}
