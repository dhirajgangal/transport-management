<?php

namespace App\Domain\Fuel\Services;

use App\Domain\Accounting\Services\DieselCorrectionService;
use App\Domain\Fleet\Enums\DriverEmploymentStatus;
use App\Domain\Fleet\Enums\OdometerSource;
use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Services\OdometerService;
use App\Domain\Fuel\Enums\DieselPaymentMode;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Fuel\Models\FuelPump;
use App\Domain\Fuel\Models\FuelPumpRate;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Shared\Exceptions\CodedInvalidArgumentException;
use App\Domain\Shared\Exceptions\DomainConflictException;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Trips\Enums\TripStatus;
use App\Domain\Trips\Models\Trip;
use App\Models\User;
use App\Policies\DriverEntryPolicy;
use App\Support\BusinessDate;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Diesel entry create/update with server-side amount snapshot (ADR-020).
 * Does not post pump ledgers in Phase 3.
 */
final class DieselEntryService
{
    public function __construct(
        private readonly DriverEntryPolicy $driverPolicy,
        private readonly OperationalAccess $access,
        private readonly FuelPumpRateService $rateService,
        private readonly OdometerService $odometerService,
        private readonly DieselCorrectionService $corrections,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): DieselEntry
    {
        return DB::transaction(function () use ($data, $actor) {
            $filledAt = $this->resolveFilledAt($data['filled_at'] ?? null, $data['filled_on'] ?? null);
            if ($this->access->isDriver($actor)) {
                // The same moment is authorised and stored, so a back-dated fill must be inside the assignment.
                $data['driver_id'] = $this->driverPolicy->authorizeDieselWrite($actor, ['filled_at' => $filledAt->toIso8601String()] + $data);
            }
            $vehicle = Vehicle::query()->findOrFail($data['vehicle_id']);
            $pump = FuelPump::query()->findOrFail($data['fuel_pump_id']);

            $this->assertActiveMasters($vehicle, $pump, $data['driver_id'] ?? null, $data['trip_id'] ?? null);

            $bill = $this->billAmount($data);
            $litres = $bill === null ? $this->positiveLitres((string) $data['litres']) : null;

            [$rate, $overridden, $overrideReason] = $this->resolveRate(
                $pump,
                $this->rateMoment($filledAt, $data['filled_on'] ?? null),
                $data['rate_per_litre'] ?? null,
                $data['rate_override_reason'] ?? null,
            );

            $this->saveRateWhenAsked($data, $pump, $rate, $filledAt, $actor);

            // The rupees on the bill are kept as they were typed; only the litres are worked out.
            $amount = $bill ?? Money::multiply((string) $litres, $rate);
            $litres ??= $this->positiveLitres(Money::divide($amount, $rate, 3));
            $odometer = number_format((float) $data['odometer_reading'], 1, '.', '');

            $entry = DieselEntry::query()->create([
                'company_id' => $vehicle->company_id,
                'client_uuid' => $data['client_uuid'] ?? null,
                'trip_id' => $data['trip_id'] ?? null,
                'vehicle_id' => $vehicle->id,
                'driver_id' => $data['driver_id'] ?? null,
                'fuel_pump_id' => $pump->id,
                'filled_on' => $data['filled_on'] ?? $filledAt->copy()->setTimezone(BusinessDate::timezone())->toDateString(),
                'filled_at' => $filledAt->utc(),
                'litres' => $litres,
                'rate_per_litre' => $rate,
                'amount' => $amount,
                'entry_basis' => $bill === null ? 'litres' : 'amount',
                'rate_overridden' => $overridden,
                'rate_override_reason' => $overrideReason,
                'odometer_reading' => $odometer,
                'is_full_tank' => (bool) ($data['is_full_tank'] ?? false),
                'payment_mode' => $data['payment_mode'] ?? DieselPaymentMode::Credit->value,
                'receipt_attachment_id' => $data['receipt_attachment_id'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->odometerService->record(
                $vehicle,
                $odometer,
                $filledAt,
                OdometerSource::Diesel,
                $actor,
                $entry,
                (bool) ($data['odometer_correction'] ?? false),
                $data['odometer_correction_reason'] ?? null,
            );

            return $entry->fresh(['fuelPump', 'vehicle', 'driver', 'trip']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(DieselEntry $entry, array $data, User $actor): DieselEntry
    {
        return DB::transaction(function () use ($entry, $data, $actor) {
            $entry = DieselEntry::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();
            if ($this->access->isDriver($actor)) {
                $this->driverPolicy->authorizeDieselWrite($actor, $data, $entry);
                if ($entry->verified_at !== null) {
                    throw new DomainConflictException('diesel_verified', 'The office has already checked this diesel entry.', [], 422);
                }
            }
            if ($entry->verified_at !== null && empty($data['correction_reason'])) {
                throw new InvalidArgumentException('Correction reason is required for verified diesel entries.');
            }

            $bill = $this->billAmount($data);
            $storedLitres = Money::normalizeQuantity((string) $entry->litres, 3);
            $litres = $bill === null && isset($data['litres']) ? $this->positiveLitres((string) $data['litres']) : $storedLitres;

            $currentDate = DateValue::toDateString($entry->filled_on);
            $newDate = isset($data['filled_on']) ? DateValue::toDateString($data['filled_on']) : $currentDate;
            $filledAt = $entry->filled_at ?? now();
            if (isset($data['filled_at']) || $newDate !== $currentDate) {
                $filledAt = $this->resolveFilledAt($data['filled_at'] ?? null, $newDate);
            }

            $pump = FuelPump::query()->findOrFail(
                isset($data['fuel_pump_id']) ? $data['fuel_pump_id'] : $entry->fuel_pump_id,
            );

            // The stored rate is a historical snapshot (ADR-020). It is resolved again only when the
            // pump changes or the caller gives a different rate, never as a side effect of an edit.
            $rate = (string) $entry->rate_per_litre;
            $overridden = (bool) $entry->rate_overridden;
            $overrideReason = $entry->rate_override_reason;
            $pumpChanged = $pump->id !== (int) $entry->fuel_pump_id;
            $rateInput = $data['rate_per_litre'] ?? null;
            if ($rateInput !== null && $rateInput !== '' && Money::normalize((string) $rateInput) === Money::normalize($rate)) {
                $rateInput = null;
            }
            if ($pumpChanged || ($rateInput !== null && $rateInput !== '')) {
                [$rate, $overridden, $overrideReason] = $this->resolveRate(
                    $pump,
                    $this->rateMoment($filledAt, $newDate),
                    $rateInput,
                    $data['rate_override_reason'] ?? ($pumpChanged ? null : $entry->rate_override_reason),
                );
            }

            $this->saveRateWhenAsked($data, $pump, $rate, $filledAt, $actor);

            $basis = (string) ($entry->entry_basis ?? 'litres');
            if ($bill !== null) {
                $amount = $bill;
                $litres = $this->positiveLitres(Money::divide($bill, $rate, 3));
                $basis = 'amount';
            } elseif ($litres === $storedLitres && Money::toApiString($rate) === Money::toApiString($entry->rate_per_litre)) {
                // Neither figure changed, so the amount is not recalculated: a typed bill amount stays exact.
                $amount = Money::toApiString($entry->amount);
            } else {
                $amount = Money::multiply($litres, $rate);
                $basis = 'litres';
            }

            $changed = [
                'litres' => $litres !== $storedLitres,
                'amount' => Money::toApiString($amount) !== Money::toApiString($entry->amount),
                'fuel_pump_id' => $pumpChanged,
                'filled_on' => $newDate !== $currentDate,
                'payment_mode' => isset($data['payment_mode']) && $data['payment_mode'] !== EnumValue::toString($entry->payment_mode),
                'trip_id' => isset($data['trip_id']) && (int) $data['trip_id'] !== (int) $entry->trip_id,
            ];
            // A posted purchase is corrected by reversal and a new posting, never edited in place.
            $payable = in_array(true, $changed, true) ? $this->corrections->postedPayable($entry) : null;
            $before = DieselCorrectionService::snapshot($entry);
            if ($payable !== null) {
                $this->corrections->assertCorrectable($payable, $entry, [
                    'amount' => Money::toApiString($amount),
                    'fuel_pump_id' => $pump->id,
                    'payment_mode' => isset($data['payment_mode']) ? (string) $data['payment_mode'] : EnumValue::toString($entry->payment_mode),
                    'filled_on' => $newDate,
                ], $data['correction_reason'] ?? null, $actor);
            }

            if (isset($data['trip_id']) && (int) $data['trip_id'] !== (int) $entry->trip_id) {
                $this->assertTripAccepts((int) $data['trip_id'], (int) $entry->vehicle_id);
            }

            $entry->fill([
                'trip_id' => $data['trip_id'] ?? $entry->trip_id,
                'driver_id' => $data['driver_id'] ?? $entry->driver_id,
                'fuel_pump_id' => $pump->id,
                'filled_on' => $newDate,
                'filled_at' => $filledAt->copy()->utc(),
                'litres' => $litres,
                'rate_per_litre' => $rate,
                'amount' => $amount,
                'entry_basis' => $basis,
                'rate_overridden' => $overridden,
                'rate_override_reason' => $overrideReason,
                'is_full_tank' => array_key_exists('is_full_tank', $data)
                    ? (bool) $data['is_full_tank']
                    : $entry->is_full_tank,
                'payment_mode' => $data['payment_mode'] ?? $entry->payment_mode,
                'receipt_attachment_id' => $data['receipt_attachment_id'] ?? $entry->receipt_attachment_id,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $entry->notes,
                'last_correction_reason' => $data['correction_reason'] ?? $entry->last_correction_reason,
                'updated_by' => $actor->id,
            ]);

            if (isset($data['odometer_reading'])) {
                $odometer = number_format((float) $data['odometer_reading'], 1, '.', '');
                // An unchanged reading is not a correction, so it adds nothing to the odometer history.
                if ($odometer !== number_format((float) $entry->getOriginal('odometer_reading'), 1, '.', '')) {
                    $entry->odometer_reading = $odometer;
                    $this->odometerService->record(
                        Vehicle::query()->findOrFail($entry->vehicle_id),
                        $odometer,
                        $filledAt,
                        OdometerSource::Diesel,
                        $actor,
                        $entry,
                        true,
                        $data['correction_reason'] ?? $data['odometer_correction_reason'] ?? 'Diesel odometer correction',
                    );
                }
            }

            $entry->save();
            if ($payable !== null) {
                $this->corrections->correct($entry, $payable, $before, (string) $data['correction_reason'], $actor);
            }

            return $entry->fresh(['fuelPump', 'vehicle', 'driver', 'trip']);
        });
    }

    /** The money paid, when the bill was entered by its amount. @param array<string, mixed> $data */
    private function billAmount(array $data): ?string
    {
        if (! isset($data['bill_amount']) || $data['bill_amount'] === '') {
            return null;
        }
        $bill = Money::normalize((string) $data['bill_amount']);
        if (bccomp($bill, '0', 2) <= 0) {
            throw new InvalidArgumentException('Bill amount must be positive.');
        }

        return $bill;
    }

    private function positiveLitres(string $litres): string
    {
        $litres = Money::normalizeQuantity($litres, 3);
        if (bccomp($litres, '0', 3) <= 0) {
            throw new InvalidArgumentException('Litres must be positive.');
        }

        return $litres;
    }

    /** A date without a time keeps the current clock time, so a back-dated entry sits on its own day. */
    private function resolveFilledAt(mixed $filledAt, mixed $filledOn): CarbonInterface
    {
        if ($filledAt !== null) {
            return $filledAt instanceof CarbonInterface ? $filledAt : Carbon::parse((string) $filledAt);
        }

        $date = $filledOn === null ? null : DateValue::toDateString($filledOn);
        if ($date === null || $date === BusinessDate::today()) {
            return now();
        }

        $clock = now(BusinessDate::timezone());

        return Carbon::parse($date, BusinessDate::timezone())->setTime($clock->hour, $clock->minute, $clock->second)->utc();
    }

    /** The pump rate of the entry date: for an earlier date, the rate that stood at the end of that day. */
    private function rateMoment(CarbonInterface $filledAt, mixed $filledOn): CarbonInterface
    {
        $date = $filledOn === null ? null : DateValue::toDateString($filledOn);
        if ($date === null || $date >= BusinessDate::today()) {
            return $filledAt->copy();
        }

        return Carbon::parse($date, BusinessDate::timezone())->endOfDay()->utc();
    }

    private function assertTripAccepts(int $tripId, int $vehicleId): void
    {
        $trip = Trip::query()->findOrFail($tripId);
        if ($trip->status === TripStatus::Cancelled) {
            throw new InvalidArgumentException('Cannot attach diesel to a cancelled trip.');
        }
        if ($trip->vehicle_id !== null && (int) $trip->vehicle_id !== $vehicleId) {
            throw new InvalidArgumentException('The trip belongs to another vehicle.');
        }
    }

    public function verify(DieselEntry $entry, User $actor): DieselEntry
    {
        if ($entry->verified_at !== null) {
            return $entry;
        }

        $entry->forceFill([
            'verified_at' => now(),
            'verified_by' => $actor->id,
            'updated_by' => $actor->id,
        ])->save();

        return $entry->fresh();
    }

    /**
     * The rate on file for a pump on a business date, or null when the pump has none for that date.
     */
    public function rateFor(FuelPump $pump, CarbonInterface $at): ?string
    {
        $applicable = $this->rateService->applicableRate($pump, $at);
        if ($applicable !== null) {
            return Money::normalize((string) $applicable->rate_per_litre);
        }
        // A pump with a rate history that starts later has no rate for this date.
        if (FuelPumpRate::query()->where('fuel_pump_id', $pump->id)->exists() || $pump->current_diesel_rate === null) {
            return null;
        }

        return Money::normalize((string) $pump->current_diesel_rate);
    }

    public function rateForDate(FuelPump $pump, string $date): ?string
    {
        return $this->rateFor($pump, $this->rateMoment(now(), $date));
    }

    /**
     * The rate last paid at this pump on or before a business date, offered when the pump has no rate on file.
     * It is only a suggestion: it never becomes pump rate history. An unverified driver entry is not used.
     *
     * @return array{rate_per_litre: string, filled_on: string}|null
     */
    public function lastPaidRate(FuelPump $pump, string $date): ?array
    {
        $driverUsers = Driver::query()->whereNotNull('user_id')->pluck('user_id');
        $last = DieselEntry::query()
            ->where('fuel_pump_id', $pump->id)
            ->whereDate('filled_on', '<=', $date)
            ->where(fn ($query) => $query->whereNotNull('verified_at')->orWhereNotIn('created_by', $driverUsers))
            ->orderByDesc('filled_on')
            ->orderByDesc('filled_at')
            ->orderByDesc('id')
            ->first(['rate_per_litre', 'filled_on']);
        if ($last === null) {
            return null;
        }

        return [
            'rate_per_litre' => Money::toApiString($last->rate_per_litre),
            'filled_on' => (string) DateValue::toDateString($last->filled_on),
        ];
    }

    /**
     * @return array{0: string, 1: bool, 2: string|null}
     */
    private function resolveRate(
        FuelPump $pump,
        CarbonInterface $at,
        mixed $overrideRate,
        mixed $overrideReason,
    ): array {
        $snapshot = $this->rateFor($pump, $at);
        $given = $overrideRate === null || $overrideRate === '' ? null : Money::normalize((string) $overrideRate);
        if ($given !== null && (float) $given <= 0) {
            throw new InvalidArgumentException('Fuel rate must be positive.');
        }
        $reason = $overrideReason === null || trim((string) $overrideReason) === '' ? null : (string) $overrideReason;

        if ($snapshot === null) {
            if ($given === null) {
                // Clients that send no rate keep the earlier behaviour: the pump's current rate.
                if ($pump->current_diesel_rate !== null) {
                    return [Money::normalize((string) $pump->current_diesel_rate), false, null];
                }
                throw new CodedInvalidArgumentException('rate_missing', 'No applicable diesel rate for this pump.');
            }

            // Nothing is being overridden, so no reason is demanded for the typed rate.
            return [$given, true, $reason ?? 'No pump rate for this date'];
        }

        if ($given === null || $given === $snapshot) {
            return [$snapshot, false, null];
        }

        // Diesel prices change often: the rate on the bill is recorded as it is, with no reason asked (UAT-013).
        // The entry stays marked as differing from the pump rate, and a reason is kept when one is given.
        return [$given, true, $reason];
    }

    /**
     * Adds the typed rate to the pump's history from this fill onwards. Earlier rows are never edited.
     *
     * @param  array<string, mixed>  $data
     */
    private function saveRateWhenAsked(array $data, FuelPump $pump, string $rate, CarbonInterface $at, User $actor): void
    {
        if (empty($data['save_rate_to_pump'])) {
            return;
        }
        if (! $this->access->can($actor, 'masters.manage')) {
            throw new AuthorizationException('Not allowed to change pump rates.');
        }
        if ($this->rateFor($pump, $at) === $rate) {
            return;
        }
        $this->rateService->addRate($pump, $rate, $at->copy(), $actor, 'Saved from a diesel entry');
    }

    private function assertActiveMasters(
        Vehicle $vehicle,
        FuelPump $pump,
        mixed $driverId,
        mixed $tripId,
    ): void {
        if ($vehicle->status !== MasterStatus::Active) {
            throw new InvalidArgumentException('Vehicle must be active.');
        }

        if ($pump->status !== MasterStatus::Active) {
            throw new InvalidArgumentException('Fuel pump must be active.');
        }

        if ($driverId !== null) {
            $driver = Driver::query()->findOrFail($driverId);
            if ($driver->employment_status !== DriverEmploymentStatus::Active) {
                throw new InvalidArgumentException('Driver must be active.');
            }
        }

        if ($tripId !== null) {
            $trip = Trip::query()->findOrFail($tripId);
            if ($trip->status === TripStatus::Cancelled) {
                throw new InvalidArgumentException('Cannot attach diesel to a cancelled trip.');
            }
        }
    }
}
