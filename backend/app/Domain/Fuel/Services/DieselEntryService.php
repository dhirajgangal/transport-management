<?php

namespace App\Domain\Fuel\Services;

use App\Domain\Fleet\Enums\DriverEmploymentStatus;
use App\Domain\Fleet\Enums\OdometerSource;
use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Services\OdometerService;
use App\Domain\Fuel\Enums\DieselPaymentMode;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Fuel\Models\FuelPump;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Trips\Enums\TripStatus;
use App\Domain\Trips\Models\Trip;
use App\Models\User;
use App\Policies\DriverEntryPolicy;
use Carbon\CarbonInterface;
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
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): DieselEntry
    {
        return DB::transaction(function () use ($data, $actor) {
            if ($this->access->isDriver($actor)) {
                $data['driver_id'] = $this->driverPolicy->authorizeDieselWrite($actor, $data);
            }
            $vehicle = Vehicle::query()->findOrFail($data['vehicle_id']);
            $pump = FuelPump::query()->findOrFail($data['fuel_pump_id']);

            $this->assertActiveMasters($vehicle, $pump, $data['driver_id'] ?? null, $data['trip_id'] ?? null);

            $filledAt = $data['filled_at'] ?? now();
            if (! $filledAt instanceof CarbonInterface) {
                $filledAt = Carbon::parse((string) $filledAt);
            }

            $litres = Money::normalizeQuantity((string) $data['litres'], 3);
            if ((float) $litres <= 0) {
                throw new InvalidArgumentException('Litres must be positive.');
            }

            [$rate, $overridden, $overrideReason] = $this->resolveRate(
                $pump,
                $filledAt,
                $data['rate_per_litre'] ?? null,
                $data['rate_override_reason'] ?? null,
            );

            $amount = Money::multiply($litres, $rate);
            $odometer = number_format((float) $data['odometer_reading'], 1, '.', '');

            $entry = DieselEntry::query()->create([
                'company_id' => $vehicle->company_id,
                'client_uuid' => $data['client_uuid'] ?? null,
                'trip_id' => $data['trip_id'] ?? null,
                'vehicle_id' => $vehicle->id,
                'driver_id' => $data['driver_id'] ?? null,
                'fuel_pump_id' => $pump->id,
                'filled_on' => $data['filled_on'] ?? $filledAt->toDateString(),
                'filled_at' => $filledAt->utc(),
                'litres' => $litres,
                'rate_per_litre' => $rate,
                'amount' => $amount,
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
        if ($entry->verified_at !== null && empty($data['correction_reason'])) {
            throw new InvalidArgumentException('Correction reason is required for verified diesel entries.');
        }

        return DB::transaction(function () use ($entry, $data, $actor) {
            if ($this->access->isDriver($actor)) {
                $entry = DieselEntry::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();
                $this->driverPolicy->authorizeDieselWrite($actor, $data, $entry);
            }
            $litres = isset($data['litres'])
                ? Money::normalizeQuantity((string) $data['litres'], 3)
                : (string) $entry->litres;

            $filledAt = $entry->filled_at ?? now();
            if (isset($data['filled_at'])) {
                $filledAt = $data['filled_at'] instanceof CarbonInterface
                    ? $data['filled_at']
                    : Carbon::parse((string) $data['filled_at']);
            }

            $pump = FuelPump::query()->findOrFail(
                isset($data['fuel_pump_id']) ? $data['fuel_pump_id'] : $entry->fuel_pump_id,
            );

            $rateInput = $data['rate_per_litre'] ?? null;
            if ($rateInput !== null || isset($data['fuel_pump_id'])) {
                [$rate, $overridden, $overrideReason] = $this->resolveRate(
                    $pump,
                    $filledAt,
                    $rateInput,
                    $data['rate_override_reason'] ?? $entry->rate_override_reason,
                );
            } else {
                $rate = (string) $entry->rate_per_litre;
                $overridden = (bool) $entry->rate_overridden;
                $overrideReason = $entry->rate_override_reason;
            }

            $amount = Money::multiply($litres, $rate);

            $entry->fill([
                'trip_id' => $data['trip_id'] ?? $entry->trip_id,
                'driver_id' => $data['driver_id'] ?? $entry->driver_id,
                'fuel_pump_id' => $pump->id,
                'filled_on' => $data['filled_on'] ?? $entry->filled_on,
                'filled_at' => $filledAt->utc(),
                'litres' => $litres,
                'rate_per_litre' => $rate,
                'amount' => $amount,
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
                $entry->odometer_reading = $odometer;
                $vehicle = Vehicle::query()->findOrFail($entry->vehicle_id);
                $this->odometerService->record(
                    $vehicle,
                    $odometer,
                    $filledAt,
                    OdometerSource::Diesel,
                    $actor,
                    $entry,
                    true,
                    $data['correction_reason'] ?? $data['odometer_correction_reason'] ?? 'Diesel odometer correction',
                );
            }

            $entry->save();

            return $entry->fresh(['fuelPump', 'vehicle', 'driver', 'trip']);
        });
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
     * @return array{0: string, 1: bool, 2: string|null}
     */
    private function resolveRate(
        FuelPump $pump,
        CarbonInterface $at,
        mixed $overrideRate,
        mixed $overrideReason,
    ): array {
        $applicable = $this->rateService->applicableRate($pump, $at);
        $snapshot = $applicable !== null ? $applicable->rate_per_litre : $pump->current_diesel_rate;

        if ($snapshot === null) {
            throw new InvalidArgumentException('No applicable diesel rate for this pump.');
        }

        $snapshot = Money::normalize((string) $snapshot);

        if ($overrideRate === null || $overrideRate === '') {
            return [$snapshot, false, null];
        }

        $normalizedOverride = Money::normalize((string) $overrideRate);
        if ($normalizedOverride === $snapshot) {
            return [$snapshot, false, null];
        }

        if ($overrideReason === null || trim((string) $overrideReason) === '') {
            throw new InvalidArgumentException('Rate override reason is required when overriding pump rate.');
        }

        return [$normalizedOverride, true, (string) $overrideReason];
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
