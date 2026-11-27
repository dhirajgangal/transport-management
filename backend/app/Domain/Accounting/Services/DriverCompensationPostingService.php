<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Fleet\Enums\DriverCompensationType;
use App\Domain\Fleet\Models\DriverCompensationEntry;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * B-DRV-03 — single authoritative accrual for daily compensation (Dr expense / Cr 2110).
 * Payment settles payable without re-expensing.
 */
final class DriverCompensationPostingService
{
    public function __construct(
        private readonly JournalPoster $poster,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function accrue(int $companyId, int $entryId, User $actor): DriverCompensationEntry
    {
        return DB::transaction(function () use ($companyId, $entryId, $actor) {
            /** @var DriverCompensationEntry $entry */
            $entry = DriverCompensationEntry::query()
                ->where('company_id', $companyId)
                ->whereKey($entryId)
                ->lockForUpdate()
                ->firstOrFail();

            if (($entry->posting_status ?? 'unposted') === 'accrued' || $entry->journal_entry_id !== null) {
                return $entry;
            }

            $amount = Money::toApiString($entry->amount);
            $expenseCode = $entry->compensation_type_snapshot === DriverCompensationType::DailyRateDriver
                ? '5120'
                : '5110';

            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => DateValue::toDateString($entry->entry_date) ?? now()->toDateString(),
                'source_type' => 'driver_compensation_entry',
                'source_id' => (string) $entry->id,
                'purpose' => 'accrual',
                'description' => 'Driver daily compensation accrual',
                'lines' => [
                    [
                        'account_code' => $expenseCode,
                        'debit' => $amount,
                        'credit' => null,
                        'driver_id' => $entry->driver_id,
                        'trip_id' => $entry->trip_id,
                    ],
                    [
                        'account_code' => '2110',
                        'debit' => null,
                        'credit' => $amount,
                        'driver_id' => $entry->driver_id,
                        'trip_id' => $entry->trip_id,
                    ],
                ],
            ], $actor);

            $entry->posting_status = 'accrued';
            $entry->journal_entry_id = $journal->id;
            $entry->updated_by = $actor->id;
            $entry->save();

            $this->auditLogger->log('driver_compensation.accrued', $actor, $companyId, $entry);

            return $entry->fresh() ?? $entry;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function pay(int $companyId, int $entryId, array $data, User $actor): DriverCompensationEntry
    {
        return DB::transaction(function () use ($companyId, $entryId, $data, $actor) {
            $entry = $this->accrue($companyId, $entryId, $actor);
            $entry = DriverCompensationEntry::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();

            $outstanding = Money::subtract(
                Money::toApiString($entry->amount),
                Money::toApiString($entry->paid_amount ?? '0'),
            );
            $amount = Money::normalize((string) ($data['amount'] ?? $outstanding));
            if (Money::compare($amount, $outstanding) === 1) {
                throw new AccountingException('Compensation payment exceeds outstanding.', 'compensation_payment_exceeds');
            }

            $paymentAccount = PaymentAccount::query()
                ->where('company_id', $companyId)
                ->whereKey($data['payment_account_id'])
                ->firstOrFail();

            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => (string) $data['payment_date'],
                'source_type' => 'driver_compensation_entry',
                'source_id' => (string) $entry->id,
                'purpose' => 'payment_'.($data['client_uuid'] ?? Str::uuid()),
                'description' => 'Driver compensation payment',
                'lines' => [
                    [
                        'account_code' => '2110',
                        'debit' => $amount,
                        'credit' => null,
                        'driver_id' => $entry->driver_id,
                        'trip_id' => $entry->trip_id,
                    ],
                    [
                        'account_id' => $paymentAccount->gl_account_id,
                        'debit' => null,
                        'credit' => $amount,
                        'payment_account_id' => $paymentAccount->id,
                        'driver_id' => $entry->driver_id,
                    ],
                ],
            ], $actor);

            $entry->paid_amount = Money::add(Money::toApiString($entry->paid_amount ?? '0'), $amount);
            $entry->payment_journal_entry_id = $journal->id;
            $entry->posting_status = Money::compare(
                Money::toApiString($entry->paid_amount),
                Money::toApiString($entry->amount),
            ) >= 0 ? 'paid' : 'partially_paid';
            $entry->updated_by = $actor->id;
            $entry->save();

            return $entry->fresh() ?? $entry;
        });
    }
}
