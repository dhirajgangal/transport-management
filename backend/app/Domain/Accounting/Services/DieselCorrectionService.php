<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\DieselEntryCorrection;
use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Accounting\Models\JournalEntryLine;
use App\Domain\Accounting\Models\Payable;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Accounting\Support\CreditTerms;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Fuel\Models\FuelPump;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;

/**
 * Corrects a diesel purchase that is already in the accounts. The original journal is never edited:
 * it is reversed on its own date and the corrected purchase is posted again. The pump bill (payable)
 * follows the corrected amount; what was already paid on it stays paid.
 *
 * Runs inside the caller's transaction, with the diesel entry row locked.
 */
final class DieselCorrectionService
{
    public function __construct(
        private readonly JournalReversalService $reversals,
        private readonly DieselPayableService $postings,
        private readonly AccountingAccess $access,
        private readonly AuditLogger $auditLogger,
    ) {}

    /** The posting of this entry, locked, or null when it is not in the accounts. */
    public function postedPayable(DieselEntry $entry): ?Payable
    {
        return Payable::query()->where('company_id', $entry->company_id)
            ->where('source_type', 'diesel_entry')->where('source_id', (string) $entry->id)
            ->lockForUpdate()->first();
    }

    /**
     * Refuses a correction this person may not make or the accounts cannot take, before anything
     * is written.
     *
     * @param  array{amount: string, fuel_pump_id: int, payment_mode: string, filled_on: string}  $after
     */
    public function assertCorrectable(Payable $payable, DieselEntry $entry, array $after, ?string $reason, User $actor): void
    {
        if (! $this->access->canReverse($actor)) {
            throw new AccountingException('This diesel entry is already in the accounts. Ask the owner to correct it.', 'diesel_posted', 422);
        }
        if ($reason === null || trim($reason) === '') {
            throw new AccountingException('Write why this posted entry is corrected.', 'correction_reason_required', 422);
        }
        if ($after['payment_mode'] !== EnumValue::toString($entry->payment_mode)) {
            // Moving a posted purchase between cash and credit changes who was paid. Not decided yet.
            throw new AccountingException('Cash or credit of a posted entry cannot be changed.', 'diesel_posted_mode', 422);
        }
        $paid = Money::toApiString($payable->allocated_amount);
        $credit = (bool) $payable->affects_payable;
        if ($credit && Money::isPositive($paid)) {
            if ($after['fuel_pump_id'] !== (int) $payable->fuel_pump_id) {
                throw new AccountingException('This pump bill is already partly paid. The pump cannot be changed.', 'diesel_correction_paid', 422);
            }
            if (Money::compare($after['amount'], $paid) === -1) {
                // Lower than what was already paid: the pump would owe money back. Not decided yet.
                throw new AccountingException('The corrected amount is less than what was already paid to the pump.', 'diesel_correction_paid', 422);
            }
        }
    }

    /**
     * @param  array<string, string|int|null>  $before
     */
    public function correct(DieselEntry $entry, Payable $payable, array $before, string $reason, User $actor): DieselEntryCorrection
    {
        $original = JournalEntry::query()->whereKey($payable->journal_entry_id)->firstOrFail();
        $correction = DieselEntryCorrection::query()->create([
            'company_id' => $entry->company_id,
            'diesel_entry_id' => $entry->id,
            'payable_id' => $payable->id,
            'reversed_journal_entry_id' => $original->id,
            'before' => $before,
            'after' => self::snapshot($entry),
            'reason' => trim($reason),
            'created_by' => $actor->id,
        ]);

        // Reversed on the original date: a closed month refuses it and nothing is saved.
        $reversal = $this->reversals->reverse($original, 'Diesel correction: '.trim($reason), $actor);

        $account = null;
        if (! $payable->affects_payable) {
            $accountId = JournalEntryLine::query()->where('journal_entry_id', $original->id)->whereNotNull('payment_account_id')->value('payment_account_id');
            $account = PaymentAccount::query()->where('company_id', $entry->company_id)->whereKey($accountId)->firstOrFail();
        }
        $journal = $this->postings->purchaseJournal($entry, 'diesel_entry_correction', (string) $correction->id, $account, $actor);

        $amount = Money::toApiString($entry->amount);
        $date = DateValue::toDateString($entry->filled_on);
        $paid = $payable->affects_payable ? Money::toApiString($payable->allocated_amount) : $amount;
        $outstanding = Money::subtract($amount, $paid);
        $payable->forceFill([
            'fuel_pump_id' => $entry->fuel_pump_id,
            'trip_id' => $entry->trip_id,
            'amount' => $amount,
            'allocated_amount' => $paid,
            'outstanding_amount' => $outstanding,
            'accounting_date' => $date,
            'due_date' => $payable->affects_payable
                ? CreditTerms::dueDate((string) $date, FuelPump::query()->whereKey($entry->fuel_pump_id)->value('payment_terms_days'))
                : $payable->due_date,
            'status' => Money::isZero($outstanding) ? 'settled' : (Money::isPositive($paid) ? 'partial' : 'open'),
            'journal_entry_id' => $journal->id,
            'updated_by' => $actor->id,
        ])->save();

        $correction->forceFill(['reversal_journal_entry_id' => $reversal->id, 'journal_entry_id' => $journal->id])->save();
        $this->auditLogger->log('diesel.posted_corrected', $actor, (int) $entry->company_id, $correction, [
            'before' => $before,
            'after' => $correction->after,
            'reason' => $correction->reason,
        ]);

        return $correction;
    }

    /** @return array<string, string|int|null> */
    public static function snapshot(DieselEntry $entry): array
    {
        return [
            'litres' => Money::normalizeQuantity((string) $entry->litres, 3),
            'rate_per_litre' => Money::toApiString($entry->rate_per_litre),
            'amount' => Money::toApiString($entry->amount),
            'fuel_pump_id' => (int) $entry->fuel_pump_id,
            'trip_id' => $entry->trip_id === null ? null : (int) $entry->trip_id,
            'filled_on' => DateValue::toDateString($entry->filled_on),
            'payment_mode' => EnumValue::toString($entry->payment_mode),
        ];
    }
}
