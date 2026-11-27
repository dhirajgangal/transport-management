<?php

namespace App\Domain\Fuel\Services;

use App\Domain\Fuel\Models\FuelTankMovement;
use App\Domain\Fuel\Models\TripFuelReading;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Trips\Models\Trip;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class TripFuelReadingService
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function upsert(Trip $trip, array $data, User $actor): TripFuelReading
    {
        $this->entitlements->assertFeature((int) $trip->company_id, 'mileage.trip');
        if ($trip->vehicle_id === null) {
            throw new InvalidArgumentException('Trip has no vehicle.');
        }

        return DB::transaction(function () use ($trip, $data, $actor) {
            if (! empty($data['client_uuid'])) {
                $existing = TripFuelReading::query()
                    ->where('company_id', $trip->company_id)
                    ->where('client_uuid', $data['client_uuid'])
                    ->lockForUpdate()
                    ->first();
                if ($existing !== null) {
                    return $existing;
                }
            }

            $openingKnown = array_key_exists('opening_tank_litres', $data)
                ? $data['opening_tank_litres'] !== null
                : (bool) ($data['opening_tank_known'] ?? false);
            $closingKnown = array_key_exists('closing_tank_litres', $data)
                ? $data['closing_tank_litres'] !== null
                : (bool) ($data['closing_tank_known'] ?? false);

            // Never coerce unknown to zero.
            $opening = $openingKnown && isset($data['opening_tank_litres'])
                ? Money::normalizeQuantity((string) $data['opening_tank_litres'], 3)
                : null;
            $closing = $closingKnown && isset($data['closing_tank_litres'])
                ? Money::normalizeQuantity((string) $data['closing_tank_litres'], 3)
                : null;

            $row = TripFuelReading::query()->updateOrCreate(
                ['trip_id' => $trip->id],
                [
                    'company_id' => $trip->company_id,
                    'vehicle_id' => $trip->vehicle_id,
                    'opening_tank_litres' => $opening,
                    'opening_tank_known' => $opening !== null,
                    'opening_recorded_at' => $opening !== null ? ($data['opening_recorded_at'] ?? now()) : null,
                    'opening_photo_attachment_id' => $data['opening_photo_attachment_id'] ?? null,
                    'closing_tank_litres' => $closing,
                    'closing_tank_known' => $closing !== null,
                    'closing_recorded_at' => $closing !== null ? ($data['closing_recorded_at'] ?? now()) : null,
                    'closing_photo_attachment_id' => $data['closing_photo_attachment_id'] ?? null,
                    'requested_method' => $data['requested_method'] ?? null,
                    'opening_full_tank_diesel_entry_id' => $data['opening_full_tank_diesel_entry_id'] ?? null,
                    'closing_full_tank_diesel_entry_id' => $data['closing_full_tank_diesel_entry_id'] ?? null,
                    'client_uuid' => $data['client_uuid'] ?? null,
                    'updated_by' => $actor->id,
                    'created_by' => $actor->id,
                ],
            );

            $this->audit->log('mileage.trip_fuel_reading.upserted', $actor, (int) $trip->company_id, $row, [
                'opening_tank_known' => $row->opening_tank_known,
                'closing_tank_known' => $row->closing_tank_known,
            ]);

            return $row->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordMovement(int $companyId, array $data, User $actor): FuelTankMovement
    {
        $this->entitlements->assertFeature($companyId, 'mileage.trip');
        $type = (string) ($data['movement_type'] ?? '');
        if (! in_array($type, ['transfer_in', 'transfer_out', 'drain', 'other'], true)) {
            throw new InvalidArgumentException('Invalid fuel tank movement type.');
        }

        return DB::transaction(function () use ($companyId, $data, $actor, $type) {
            if (! empty($data['client_uuid'])) {
                $existing = FuelTankMovement::query()
                    ->where('company_id', $companyId)
                    ->where('client_uuid', $data['client_uuid'])
                    ->lockForUpdate()
                    ->first();
                if ($existing !== null) {
                    return $existing;
                }
            }

            $row = FuelTankMovement::query()->create([
                'company_id' => $companyId,
                'vehicle_id' => (int) $data['vehicle_id'],
                'trip_id' => $data['trip_id'] ?? null,
                'movement_type' => $type,
                'litres' => Money::normalizeQuantity((string) $data['litres'], 3),
                'occurred_at' => $data['occurred_at'] ?? now(),
                'notes' => $data['notes'] ?? null,
                'client_uuid' => $data['client_uuid'] ?? null,
                'created_by' => $actor->id,
            ]);

            $this->audit->log('mileage.tank_movement.created', $actor, $companyId, $row, [
                'movement_type' => $type,
            ]);

            return $row;
        });
    }
}
