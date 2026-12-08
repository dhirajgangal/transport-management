<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Accounting\Models\Payable;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Accounting\Support\CreditTerms;
use App\Domain\Fuel\Enums\DieselPaymentMode;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Fuel\Models\FuelPump;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use App\Support\BusinessDate;
use Illuminate\Support\Facades\DB;

final class DieselPayableService
{
    public function __construct(
        private readonly JournalPoster $poster,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Post verified diesel entry. Cash mode requires explicit payment_account_id.
     */
    public function postDieselEntry(DieselEntry $entry, User $actor, ?int $paymentAccountId = null): Payable
    {
        return DB::transaction(function () use ($entry, $actor, $paymentAccountId) {
            $locked = DieselEntry::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();

            if ($locked->verified_at === null) {
                throw new AccountingException('Diesel entry must be verified before posting.', 'diesel_not_verified', 422);
            }

            $existing = Payable::query()
                ->where('company_id', $locked->company_id)
                ->where('source_type', 'diesel_entry')
                ->where('source_id', (string) $locked->id)
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                return $existing;
            }

            $amount = Money::toApiString($locked->amount);
            $date = DateValue::toDateString($locked->filled_on) ?? BusinessDate::today();
            $mode = $locked->payment_mode instanceof DieselPaymentMode
                ? $locked->payment_mode
                : DieselPaymentMode::from((string) $locked->payment_mode);

            if ($mode === DieselPaymentMode::Credit) {
                $journal = $this->purchaseJournal($locked, 'diesel_entry', (string) $locked->id, null, $actor);

                $payable = Payable::query()->create([
                    'company_id' => $locked->company_id,
                    'fuel_pump_id' => $locked->fuel_pump_id,
                    'diesel_entry_id' => $locked->id,
                    'vehicle_id' => $locked->vehicle_id,
                    'trip_id' => $locked->trip_id,
                    'payable_type' => 'diesel_credit',
                    'payment_mode' => 'credit',
                    'affects_payable' => true,
                    'amount' => $amount,
                    'allocated_amount' => '0.00',
                    'outstanding_amount' => $amount,
                    'accounting_date' => $date,
                    'due_date' => CreditTerms::dueDate($date, FuelPump::query()->whereKey($locked->fuel_pump_id)->value('payment_terms_days')),
                    'status' => 'open',
                    'source_type' => 'diesel_entry',
                    'source_id' => (string) $locked->id,
                    'journal_entry_id' => $journal->id,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);
            } else {
                if ($paymentAccountId === null) {
                    throw new AccountingException(
                        'Cash diesel posting requires an explicit payment_account_id — never auto-selected.',
                        'payment_account_required',
                        422,
                    );
                }

                $paymentAccount = PaymentAccount::query()
                    ->where('company_id', $locked->company_id)
                    ->whereKey($paymentAccountId)
                    ->firstOrFail();

                $journal = $this->purchaseJournal($locked, 'diesel_entry', (string) $locked->id, $paymentAccount, $actor);

                // History row — does not increase credit payable outstanding.
                $payable = Payable::query()->create([
                    'company_id' => $locked->company_id,
                    'fuel_pump_id' => $locked->fuel_pump_id,
                    'diesel_entry_id' => $locked->id,
                    'vehicle_id' => $locked->vehicle_id,
                    'trip_id' => $locked->trip_id,
                    'payable_type' => 'diesel_cash',
                    'payment_mode' => 'cash',
                    'affects_payable' => false,
                    'amount' => $amount,
                    'allocated_amount' => $amount,
                    'outstanding_amount' => '0.00',
                    'accounting_date' => $date,
                    'status' => 'settled',
                    'source_type' => 'diesel_entry',
                    'source_id' => (string) $locked->id,
                    'journal_entry_id' => $journal->id,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);
            }

            $this->auditLogger->log('payable.diesel_posted', $actor, (int) $locked->company_id, $payable);

            return $payable;
        });
    }

    /**
     * The journal of one diesel purchase: diesel expense against the pump payable (credit) or the
     * paying account (cash). A correction posts the same journal under its own source.
     */
    public function purchaseJournal(DieselEntry $entry, string $sourceType, string $sourceId, ?PaymentAccount $paymentAccount, User $actor): JournalEntry
    {
        $amount = Money::toApiString($entry->amount);
        $dimensions = [
            'fuel_pump_id' => $entry->fuel_pump_id,
            'vehicle_id' => $entry->vehicle_id,
            'trip_id' => $entry->trip_id,
        ];
        $credit = $paymentAccount === null
            ? ['account_code' => '2000', 'credit' => $amount] + $dimensions
            : ['account_id' => $paymentAccount->gl_account_id, 'credit' => $amount, 'payment_account_id' => $paymentAccount->id] + $dimensions;

        return $this->poster->post([
            'company_id' => (int) $entry->company_id,
            'accounting_date' => DateValue::toDateString($entry->filled_on) ?? BusinessDate::today(),
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'purpose' => $paymentAccount === null ? 'credit_purchase' : 'cash_purchase',
            'description' => $paymentAccount === null ? 'Credit diesel purchase' : 'Cash diesel purchase',
            'lines' => [['account_code' => '5000', 'debit' => $amount] + $dimensions, $credit],
        ], $actor);
    }
}
