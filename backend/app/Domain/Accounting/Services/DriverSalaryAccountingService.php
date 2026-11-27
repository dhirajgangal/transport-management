<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\DocumentStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\DriverSalaryHistory;
use App\Domain\Accounting\Models\DriverSalaryPayment;
use App\Domain\Accounting\Models\DriverSalaryRecord;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Fleet\Enums\DriverCompensationType;
use App\Domain\Fleet\Models\Driver;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DriverSalaryAccountingService
{
    public function __construct(
        private readonly JournalPoster $poster,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function addSalaryHistory(int $companyId, int $driverId, array $data, User $actor): DriverSalaryHistory
    {
        $driver = Driver::query()->where('company_id', $companyId)->whereKey($driverId)->firstOrFail();
        $from = (string) $data['effective_from'];

        $overlap = DriverSalaryHistory::query()
            ->where('driver_id', $driver->id)
            ->where('status', 'active')
            ->where('effective_from', '<=', $data['effective_to'] ?? '9999-12-31')
            ->where(function ($q) use ($from): void {
                $q->whereNull('effective_to')->orWhere('effective_to', '>=', $from);
            })
            ->exists();
        if ($overlap) {
            // Close previous open-ended rows ending day before new start.
            DriverSalaryHistory::query()
                ->where('driver_id', $driver->id)
                ->where('status', 'active')
                ->whereNull('effective_to')
                ->where('effective_from', '<', $from)
                ->update([
                    'effective_to' => Carbon::parse($from)->subDay()->toDateString(),
                    'updated_by' => $actor->id,
                ]);
        }

        return DriverSalaryHistory::query()->create([
            'company_id' => $companyId,
            'uuid' => (string) Str::uuid(),
            'driver_id' => $driver->id,
            'compensation_type' => DriverCompensationType::from((string) $data['compensation_type']),
            'monthly_salary_amount' => isset($data['monthly_salary_amount'])
                ? Money::normalize((string) $data['monthly_salary_amount']) : null,
            'daily_allowance_amount' => isset($data['daily_allowance_amount'])
                ? Money::normalize((string) $data['daily_allowance_amount']) : null,
            'daily_wage_amount' => isset($data['daily_wage_amount'])
                ? Money::normalize((string) $data['daily_wage_amount']) : null,
            'effective_from' => $from,
            'effective_to' => $data['effective_to'] ?? null,
            'status' => 'active',
            'notes' => $data['notes'] ?? null,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);
    }

    /**
     * Accrue monthly salary: Dr 5100 / Cr 2100.
     *
     * @param  array<string, mixed>  $data
     */
    public function accrueSalary(array $data, User $actor): DriverSalaryRecord
    {
        return DB::transaction(function () use ($data, $actor) {
            $companyId = (int) $data['company_id'];
            $driver = Driver::query()->where('company_id', $companyId)->whereKey($data['driver_id'])->firstOrFail();
            $gross = Money::normalize((string) $data['gross_amount']);
            $adjustment = isset($data['adjustment_amount'])
                ? Money::normalize((string) $data['adjustment_amount']) : '0.00';
            $payable = Money::add($gross, $adjustment);

            $sourceId = (string) ($data['client_uuid'] ?? 'salary_'.$driver->id.'_'.$data['period_label']);
            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => (string) $data['period_end'],
                'source_type' => 'driver_salary_record',
                'source_id' => $sourceId,
                'purpose' => 'accrual',
                'description' => 'Driver salary accrual '.$data['period_label'],
                'lines' => [
                    [
                        'account_code' => '5100',
                        'debit' => $payable,
                        'credit' => null,
                        'driver_id' => $driver->id,
                    ],
                    [
                        'account_code' => '2100',
                        'debit' => null,
                        'credit' => $payable,
                        'driver_id' => $driver->id,
                    ],
                ],
            ], $actor);

            $record = DriverSalaryRecord::query()->create([
                'company_id' => $companyId,
                'client_uuid' => $data['client_uuid'] ?? null,
                'driver_id' => $driver->id,
                'salary_history_id' => $data['salary_history_id'] ?? null,
                'period_label' => $data['period_label'],
                'period_start' => $data['period_start'],
                'period_end' => $data['period_end'],
                'gross_amount' => $gross,
                'adjustment_amount' => $adjustment,
                'payable_amount' => $payable,
                'paid_amount' => '0.00',
                'outstanding_amount' => $payable,
                'status' => 'accrued',
                'accrual_journal_entry_id' => $journal->id,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->auditLogger->log('driver_salary.accrued', $actor, $companyId, $record);

            return $record;
        });
    }

    /**
     * Pay salary: Dr 2100 / Cr cash. Does not re-expense.
     *
     * @param  array<string, mixed>  $data
     */
    public function paySalary(int $companyId, int $recordId, array $data, User $actor): DriverSalaryPayment
    {
        return DB::transaction(function () use ($companyId, $recordId, $data, $actor) {
            /** @var DriverSalaryRecord $record */
            $record = DriverSalaryRecord::query()
                ->where('company_id', $companyId)
                ->whereKey($recordId)
                ->lockForUpdate()
                ->firstOrFail();

            $amount = Money::normalize((string) $data['amount']);
            if (Money::compare($amount, Money::toApiString($record->outstanding_amount)) === 1) {
                throw new AccountingException('Payment exceeds salary outstanding.', 'salary_payment_exceeds_outstanding');
            }

            $paymentAccount = PaymentAccount::query()
                ->where('company_id', $companyId)
                ->whereKey($data['payment_account_id'])
                ->firstOrFail();

            $sourceId = (string) ($data['client_uuid'] ?? 'salary_pay_'.$record->id.'_'.Str::uuid());
            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => (string) $data['payment_date'],
                'source_type' => 'driver_salary_payment',
                'source_id' => $sourceId,
                'purpose' => 'payment',
                'description' => 'Driver salary payment',
                'lines' => [
                    [
                        'account_code' => '2100',
                        'debit' => $amount,
                        'credit' => null,
                        'driver_id' => $record->driver_id,
                    ],
                    [
                        'account_id' => $paymentAccount->gl_account_id,
                        'debit' => null,
                        'credit' => $amount,
                        'payment_account_id' => $paymentAccount->id,
                        'driver_id' => $record->driver_id,
                    ],
                ],
            ], $actor);

            $payment = DriverSalaryPayment::query()->create([
                'company_id' => $companyId,
                'client_uuid' => $data['client_uuid'] ?? null,
                'driver_salary_record_id' => $record->id,
                'payment_date' => $data['payment_date'],
                'amount' => $amount,
                'payment_account_id' => $paymentAccount->id,
                'status' => DocumentStatus::Posted->value,
                'journal_entry_id' => $journal->id,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $record->paid_amount = Money::add(Money::toApiString($record->paid_amount), $amount);
            $record->outstanding_amount = Money::subtract(
                Money::toApiString($record->payable_amount),
                Money::toApiString($record->paid_amount),
            );
            $record->status = Money::isZero($record->outstanding_amount) ? 'paid' : 'partially_paid';
            $record->updated_by = $actor->id;
            $record->save();

            return $payment;
        });
    }
}
