<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\DocumentStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\DriverSalaryAdvance;
use App\Domain\Accounting\Models\DriverSalaryAdvanceAllocation;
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
        private readonly ChartOfAccountsSeeder $chart,
    ) {}

    /**
     * Money given against salary before it is settled: Dr 1210 / Cr cash. Not an expense and not a
     * trip advance. Nothing is set off until someone allocates it.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordAdvance(int $companyId, int $driverId, array $data, User $actor): DriverSalaryAdvance
    {
        return DB::transaction(function () use ($companyId, $driverId, $data, $actor) {
            $driver = Driver::query()->where('company_id', $companyId)->whereKey($driverId)->lockForUpdate()->firstOrFail();
            $clientUuid = $data['client_uuid'] ?? null;
            if ($clientUuid !== null) {
                $existing = DriverSalaryAdvance::query()->where('company_id', $companyId)->where('client_uuid', $clientUuid)->first();
                if ($existing !== null) {
                    return $existing;
                }
            }
            $amount = Money::normalize((string) $data['amount']);
            if (! Money::isPositive($amount)) {
                throw new AccountingException('Enter an amount above zero.', 'invalid_amount');
            }
            $paymentAccount = PaymentAccount::query()->where('company_id', $companyId)->whereKey($data['payment_account_id'])->firstOrFail();
            // Companies set up before this account existed get it here; existing accounts are untouched.
            $this->chart->seedForCompany($companyId, $actor);
            $advance = DriverSalaryAdvance::query()->create([
                'company_id' => $companyId,
                'client_uuid' => $clientUuid,
                'driver_id' => $driver->id,
                'advance_date' => $data['advance_date'],
                'amount' => $amount,
                'allocated_amount' => '0.00',
                'payment_account_id' => $paymentAccount->id,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);
            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => (string) $data['advance_date'],
                'source_type' => 'driver_salary_advance',
                'source_id' => (string) $advance->id,
                'purpose' => 'issue',
                'description' => 'Driver salary advance',
                'lines' => [
                    ['account_code' => '1210', 'debit' => $amount, 'credit' => null, 'driver_id' => $driver->id],
                    ['account_id' => $paymentAccount->gl_account_id, 'debit' => null, 'credit' => $amount, 'payment_account_id' => $paymentAccount->id, 'driver_id' => $driver->id],
                ],
            ], $actor);
            $advance->journal_entry_id = $journal->id;
            $advance->save();
            $this->auditLogger->log('driver_salary.advance_recorded', $actor, $companyId, $advance);

            return $advance;
        });
    }

    /**
     * Set part of an advance against one salary: Dr 2100 / Cr 1210. No money moves.
     *
     * @param  array<string, mixed>  $data
     */
    public function allocateAdvance(int $companyId, int $advanceId, array $data, User $actor): DriverSalaryAdvanceAllocation
    {
        return DB::transaction(function () use ($companyId, $advanceId, $data, $actor) {
            $driverId = DriverSalaryAdvance::query()->where('company_id', $companyId)->whereKey($advanceId)->firstOrFail()->driver_id;
            Driver::query()->whereKey($driverId)->lockForUpdate()->firstOrFail();
            $advance = DriverSalaryAdvance::query()->where('company_id', $companyId)->whereKey($advanceId)->lockForUpdate()->firstOrFail();
            $record = DriverSalaryRecord::query()->where('company_id', $companyId)->where('driver_id', $driverId)
                ->whereKey($data['salary_record_id'])->lockForUpdate()->firstOrFail();

            $amount = Money::normalize((string) $data['amount']);
            $left = Money::subtract(Money::toApiString($advance->amount), Money::toApiString($advance->allocated_amount));
            if (! Money::isPositive($amount) || Money::compare($amount, $left) === 1) {
                throw new AccountingException('Amount exceeds what is left of this advance.', 'allocation_exceeds_advance');
            }
            if (Money::compare($amount, Money::toApiString($record->outstanding_amount)) === 1) {
                throw new AccountingException('Amount exceeds salary outstanding.', 'salary_payment_exceeds_outstanding');
            }

            $allocation = DriverSalaryAdvanceAllocation::query()->create([
                'company_id' => $companyId,
                'driver_salary_advance_id' => $advance->id,
                'driver_salary_record_id' => $record->id,
                'allocation_date' => $data['allocation_date'],
                'amount' => $amount,
                'created_by' => $actor->id,
            ]);
            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => (string) $data['allocation_date'],
                'source_type' => 'driver_salary_advance_allocation',
                'source_id' => (string) $allocation->id,
                'purpose' => 'allocation',
                'description' => 'Salary advance set against salary',
                'lines' => [
                    ['account_code' => '2100', 'debit' => $amount, 'credit' => null, 'driver_id' => $driverId],
                    ['account_code' => '1210', 'debit' => null, 'credit' => $amount, 'driver_id' => $driverId],
                ],
            ], $actor);
            $allocation->journal_entry_id = $journal->id;
            $allocation->save();

            $advance->allocated_amount = Money::add(Money::toApiString($advance->allocated_amount), $amount);
            $advance->save();
            $record->advance_allocated_amount = Money::add(Money::toApiString($record->advance_allocated_amount ?? '0'), $amount);
            $this->settle($record, $actor);
            $this->auditLogger->log('driver_salary.advance_allocated', $actor, $companyId, $allocation);

            return $allocation;
        });
    }

    private function settle(DriverSalaryRecord $record, User $actor): void
    {
        $record->outstanding_amount = Money::subtract(
            Money::subtract(Money::toApiString($record->payable_amount), Money::toApiString($record->paid_amount)),
            Money::toApiString($record->advance_allocated_amount ?? '0'),
        );
        $record->status = Money::isZero($record->outstanding_amount) ? 'paid' : 'partially_paid';
        $record->updated_by = $actor->id;
        $record->save();
    }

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
            Driver::query()->whereKey($driver->id)->lockForUpdate()->firstOrFail();
            $clientUuid = $data['client_uuid'] ?? null;
            $overlapping = DriverSalaryRecord::query()
                ->where('company_id', $companyId)
                ->where('driver_id', $driver->id)
                ->where('status', '!=', 'reversed')
                ->whereDate('period_start', '<=', $data['period_end'])
                ->whereDate('period_end', '>=', $data['period_start'])
                ->first();
            if ($overlapping !== null) {
                if ($clientUuid !== null && $overlapping->client_uuid === $clientUuid) {
                    return $overlapping;
                }
                throw new AccountingException('Salary is already accrued for part of this period.', 'salary_period_exists');
            }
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
            $this->settle($record, $actor);

            return $payment;
        });
    }
}
