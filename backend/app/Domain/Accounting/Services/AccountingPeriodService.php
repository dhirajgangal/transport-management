<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\AccountingPeriodStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\AccountingPeriod;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class AccountingPeriodService
{
    /**
     * Ensure a monthly period exists for the accounting date (company Asia/Kolkata business date).
     */
    public function ensureMonthlyPeriod(int $companyId, string $accountingDate, ?User $actor = null): AccountingPeriod
    {
        $date = CarbonImmutable::parse($accountingDate)->startOfDay();
        $code = $date->format('Y-m');

        return DB::transaction(function () use ($companyId, $date, $code, $actor) {
            $existing = AccountingPeriod::query()
                ->where('company_id', $companyId)
                ->where('code', $code)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $starts = $date->startOfMonth();
            $ends = $date->endOfMonth();

            $this->assertNoOverlap($companyId, $starts->toDateString(), $ends->toDateString());

            return AccountingPeriod::query()->create([
                'company_id' => $companyId,
                'code' => $code,
                'year' => (int) $starts->year,
                'month' => (int) $starts->month,
                'starts_on' => $starts->toDateString(),
                'ends_on' => $ends->toDateString(),
                'status' => AccountingPeriodStatus::Open,
                'created_by' => $actor?->id,
                'updated_by' => $actor?->id,
            ]);
        });
    }

    public function assertWritableForDate(int $companyId, string $accountingDate): AccountingPeriod
    {
        $period = $this->ensureMonthlyPeriod($companyId, $accountingDate);

        if (! $period->isWritable()) {
            $status = EnumValue::toString($period->status) ?? 'unknown';
            throw new AccountingException(
                "Accounting period {$period->code} is {$status} and cannot accept posts.",
                'period_locked',
                422,
            );
        }

        $date = CarbonImmutable::parse($accountingDate)->toDateString();
        $startsOn = DateValue::toDateString($period->starts_on);
        $endsOn = DateValue::toDateString($period->ends_on);
        if ($startsOn === null || $endsOn === null || $date < $startsOn || $date > $endsOn) {
            throw new AccountingException('Accounting date is outside the period range.', 'invalid_accounting_date', 422);
        }

        return $period;
    }

    public function lockPeriod(AccountingPeriod $period, User $actor): AccountingPeriod
    {
        if ($period->status === AccountingPeriodStatus::Locked) {
            return $period;
        }

        $period->forceFill([
            'status' => AccountingPeriodStatus::Locked,
            'locked_at' => now(),
            'locked_by' => $actor->id,
            'updated_by' => $actor->id,
        ])->save();

        return $period->fresh();
    }

    private function assertNoOverlap(int $companyId, string $startsOn, string $endsOn): void
    {
        $overlap = AccountingPeriod::query()
            ->where('company_id', $companyId)
            ->where('starts_on', '<=', $endsOn)
            ->where('ends_on', '>=', $startsOn)
            ->exists();

        if ($overlap) {
            throw new AccountingException('Accounting periods must not overlap.', 'period_overlap', 422);
        }
    }
}
