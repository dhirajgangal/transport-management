<?php

namespace App\Domain\Fleet\Services;

use App\Domain\Fleet\Enums\DriverCompensationType;
use App\Domain\Fleet\Enums\PartnershipStatus;
use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\DriverCompensationEntry;
use App\Domain\Fleet\Models\DriverCompensationRate;
use App\Domain\Fleet\Support\InclusiveTripDayCounter;
use App\Domain\Shared\Support\Money;
use App\Domain\Trips\Models\Trip;
use App\Models\User;
use App\Support\BusinessDate;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Configurable driver daily allowance / daily wage capture (Phase 3.1B).
 * Journal posting deferred to Phase 4E. Defaults are seed values only — never hardcoded in calc paths.
 *
 * B-DRV-01 / ADR-037: no maximum day cap — amount = eligible days × applicable daily rate (BCMath).
 * ADR-040: inclusive calendar days (departure+return); salaried daily allowance is additive to monthly salary.
 */
final class DriverCompensationService
{
    private readonly InclusiveTripDayCounter $dayCounter;

    public function __construct(?InclusiveTripDayCounter $dayCounter = null)
    {
        $this->dayCounter = $dayCounter ?? new InclusiveTripDayCounter;
    }

    /**
     * Suggested seed defaults for new companies (not runtime constants for math).
     *
     * @return array{salaried_daily_allowance: string, daily_rate_wage: string}
     */
    public static function suggestedSeedDefaults(): array
    {
        return [
            'salaried_daily_allowance' => '900.00',
            'daily_rate_wage' => '1400.00',
        ];
    }

    public function seedCompanyDefaults(int $companyId, ?User $actor = null): void
    {
        $defaults = self::suggestedSeedDefaults();

        foreach ([
            [
                'compensation_type' => DriverCompensationType::SalariedDriver->value,
                'daily_allowance_amount' => $defaults['salaried_daily_allowance'],
                'daily_wage_amount' => null,
            ],
            [
                'compensation_type' => DriverCompensationType::DailyRateDriver->value,
                'daily_allowance_amount' => null,
                'daily_wage_amount' => $defaults['daily_rate_wage'],
            ],
        ] as $row) {
            DriverCompensationRate::withoutGlobalScopes()->updateOrCreate(
                [
                    'company_id' => $companyId,
                    'driver_id' => null,
                    'compensation_type' => $row['compensation_type'],
                    'is_company_default' => true,
                    'effective_from' => '2020-01-01',
                ],
                [
                    'daily_allowance_amount' => $row['daily_allowance_amount'],
                    'daily_wage_amount' => $row['daily_wage_amount'],
                    // No business max-day cap (B-DRV-01 / ADR-037).
                    'max_selectable_days' => null,
                    'status' => PartnershipStatus::Active->value,
                    'created_by' => $actor?->id,
                    'updated_by' => $actor?->id,
                ],
            );
        }
    }

    public function resolveApplicableRate(
        Driver $driver,
        DriverCompensationType $type,
        string $onDate,
    ): ?DriverCompensationRate {
        $driverSpecific = DriverCompensationRate::query()
            ->where('company_id', $driver->company_id)
            ->where('driver_id', $driver->id)
            ->where('compensation_type', $type->value)
            ->where('status', PartnershipStatus::Active)
            ->where('effective_from', '<=', $onDate)
            ->where(function ($q) use ($onDate): void {
                $q->whereNull('effective_to')->orWhere('effective_to', '>=', $onDate);
            })
            ->orderByDesc('effective_from')
            ->first();

        if ($driverSpecific !== null) {
            return $driverSpecific;
        }

        return DriverCompensationRate::query()
            ->where('company_id', $driver->company_id)
            ->whereNull('driver_id')
            ->where('compensation_type', $type->value)
            ->where('status', PartnershipStatus::Active)
            ->where('effective_from', '<=', $onDate)
            ->where(function ($q) use ($onDate): void {
                $q->whereNull('effective_to')->orWhere('effective_to', '>=', $onDate);
            })
            ->orderByDesc('effective_from')
            ->first();
    }

    /**
     * Inclusive calendar days for a trip window (company timezone).
     */
    public function countInclusiveDays(
        string $departureDate,
        string $returnDate,
        string $timezone = 'Asia/Kolkata',
    ): int {
        return $this->dayCounter->count($departureDate, $returnDate, $timezone);
    }

    /**
     * Resolve eligible days from explicit count or inclusive date range.
     *
     * @param  array{days?: int|null, departure_date?: string|null, return_date?: string|null, timezone?: string|null}  $input
     */
    public function resolveEligibleDays(array $input): int
    {
        $hasDays = array_key_exists('days', $input) && $input['days'] !== null && $input['days'] !== '';
        $hasRange = ! empty($input['departure_date']) && ! empty($input['return_date']);

        if ($hasDays && $hasRange) {
            $counted = $this->countInclusiveDays(
                (string) $input['departure_date'],
                (string) $input['return_date'],
                (string) ($input['timezone'] ?? 'Asia/Kolkata'),
            );
            if ((int) $input['days'] !== $counted) {
                throw new InvalidArgumentException(
                    "Provided days ({$input['days']}) do not match inclusive trip days ({$counted}).",
                );
            }

            return $counted;
        }

        if ($hasRange) {
            return $this->countInclusiveDays(
                (string) $input['departure_date'],
                (string) $input['return_date'],
                (string) ($input['timezone'] ?? 'Asia/Kolkata'),
            );
        }

        if ($hasDays) {
            return (int) $input['days'];
        }

        throw new InvalidArgumentException('Provide days or departure_date and return_date.');
    }

    /**
     * @return array{
     *   days: int,
     *   rate: string,
     *   amount: string,
     *   max_selectable_days: int|null,
     *   compensation_type: string,
     *   rate_id: int,
     *   additive_to_monthly_salary: bool,
     *   day_count_method: string
     * }
     */
    public function calculate(Driver $driver, DriverCompensationType $type, int $days, string $onDate): array
    {
        if ($days < 1) {
            throw new InvalidArgumentException('Compensation days must be at least 1.');
        }

        // Technical storage bound only (unsigned smallint) — not a business trip-duration cap.
        if ($days > 65535) {
            throw new InvalidArgumentException('Compensation days exceed storage limit.');
        }

        $rateRow = $this->resolveApplicableRate($driver, $type, $onDate);
        if ($rateRow === null) {
            throw new InvalidArgumentException('No active compensation rate configured for this driver type.');
        }

        $rate = $type === DriverCompensationType::SalariedDriver
            ? Money::normalize((string) ($rateRow->daily_allowance_amount ?? '0'))
            : Money::normalize((string) ($rateRow->daily_wage_amount ?? '0'));

        if (! Money::isPositive($rate)) {
            throw new InvalidArgumentException('Configured compensation rate must be positive.');
        }

        // Formula (ADR-037): eligible days × applicable daily rate. No silent truncation.
        $amount = Money::multiply($rate, (string) $days, 2);

        return [
            'days' => $days,
            'rate' => $rate,
            'amount' => $amount,
            'max_selectable_days' => $rateRow->max_selectable_days !== null
                ? (int) $rateRow->max_selectable_days
                : null,
            'compensation_type' => $type->value,
            'rate_id' => $rateRow->id,
            // ADR-040: salaried daily allowance is in addition to monthly salary — never substitutes it.
            'additive_to_monthly_salary' => $type === DriverCompensationType::SalariedDriver,
            'day_count_method' => 'inclusive_calendar_days',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordEntry(Trip $trip, Driver $driver, array $data, User $actor): DriverCompensationEntry
    {
        if ($trip->driver_id !== null && (int) $trip->driver_id !== (int) $driver->id) {
            throw new InvalidArgumentException('Compensation driver must match the trip driver.');
        }

        $type = $driver->compensation_type
            ?? DriverCompensationType::tryFrom((string) ($data['compensation_type'] ?? ''))
            ?? throw new InvalidArgumentException('Driver compensation type is required.');

        if ($type === DriverCompensationType::SalariedDriver && $driver->compensation_type === DriverCompensationType::DailyRateDriver) {
            throw new InvalidArgumentException('Cannot record daily allowance for a daily-rate driver.');
        }
        if ($type === DriverCompensationType::DailyRateDriver && $driver->compensation_type === DriverCompensationType::SalariedDriver) {
            throw new InvalidArgumentException('Cannot record daily wages for a salaried driver.');
        }

        $entryDate = (string) ($data['entry_date'] ?? BusinessDate::today());
        $timezone = (string) ($data['timezone'] ?? 'Asia/Kolkata');
        $days = $this->resolveEligibleDays([
            'days' => $data['days'] ?? null,
            'departure_date' => $data['departure_date'] ?? null,
            'return_date' => $data['return_date'] ?? null,
            'timezone' => $timezone,
        ]);
        $calc = $this->calculate($driver, $type, $days, $entryDate);

        return DB::transaction(function () use ($trip, $driver, $data, $actor, $type, $calc, $entryDate) {
            // One compensation entry per trip and driver; the lock stops two requests both passing.
            Trip::query()->whereKey($trip->id)->lockForUpdate()->firstOrFail();
            if (DriverCompensationEntry::query()->where('trip_id', $trip->id)->where('driver_id', $driver->id)->exists()) {
                throw new InvalidArgumentException('Compensation is already recorded for this driver on this trip.');
            }

            return DriverCompensationEntry::query()->create([
                'company_id' => $trip->company_id,
                'client_uuid' => $data['client_uuid'] ?? null,
                'trip_id' => $trip->id,
                'driver_id' => $driver->id,
                'compensation_type_snapshot' => $type->value,
                'days' => $calc['days'],
                'rate_snapshot' => $calc['rate'],
                'amount' => $calc['amount'],
                'configured_max_days_snapshot' => $calc['max_selectable_days'],
                'rate_id' => $calc['rate_id'],
                'entry_date' => $entryDate,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
        });
    }
}
