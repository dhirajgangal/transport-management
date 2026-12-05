<?php

namespace App\Domain\Fuel\Services;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Fuel\Models\FuelTankMovement;
use App\Domain\Fuel\Models\TripFuelReading;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\Shared\Models\Attachment;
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

            // A field left out of the request keeps its saved value, so recording the closing level
            // later does not erase the opening one. An explicit null clears it.
            $current = TripFuelReading::query()->where('trip_id', $trip->id)->lockForUpdate()->first();
            $keep = fn (string $key): mixed => array_key_exists($key, $data) ? $data[$key] : $current?->getAttribute($key);
            $this->assertOwnReferences($trip, $data);

            // Never coerce unknown to zero.
            $level = fn (string $key): ?string => ($value = $keep($key)) !== null
                ? Money::normalizeQuantity((string) $value, 3)
                : null;
            $opening = $level('opening_tank_litres');
            $closing = $level('closing_tank_litres');
            $recordedAt = fn (string $side, ?string $litres): mixed => $litres === null ? null
                : ($data["{$side}_recorded_at"] ?? (array_key_exists("{$side}_tank_litres", $data) ? null : $current?->getAttribute("{$side}_recorded_at")) ?? now());

            $row = TripFuelReading::query()->updateOrCreate(
                ['trip_id' => $trip->id],
                [
                    'company_id' => $trip->company_id,
                    'vehicle_id' => $trip->vehicle_id,
                    'opening_tank_litres' => $opening,
                    'opening_tank_known' => $opening !== null,
                    'opening_recorded_at' => $recordedAt('opening', $opening),
                    'opening_photo_attachment_id' => $keep('opening_photo_attachment_id'),
                    'closing_tank_litres' => $closing,
                    'closing_tank_known' => $closing !== null,
                    'closing_recorded_at' => $recordedAt('closing', $closing),
                    'closing_photo_attachment_id' => $keep('closing_photo_attachment_id'),
                    'requested_method' => $keep('requested_method'),
                    'opening_full_tank_diesel_entry_id' => $keep('opening_full_tank_diesel_entry_id'),
                    'closing_full_tank_diesel_entry_id' => $keep('closing_full_tank_diesel_entry_id'),
                    'client_uuid' => $data['client_uuid'] ?? null,
                    'updated_by' => $actor->id,
                    'created_by' => $current !== null ? $current->getAttribute('created_by') : $actor->id,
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

        if (! Vehicle::query()->where('company_id', $companyId)->whereKey((int) $data['vehicle_id'])->exists()) {
            throw new InvalidArgumentException('Vehicle not found.');
        }
        if (! empty($data['trip_id']) && ! Trip::query()->where('company_id', $companyId)
            ->where('vehicle_id', (int) $data['vehicle_id'])->whereKey((int) $data['trip_id'])->exists()) {
            throw new InvalidArgumentException('The trip does not belong to this vehicle.');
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

    /**
     * Photos must be this company's attachments and full-tank entries must be this vehicle's.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertOwnReferences(Trip $trip, array $data): void
    {
        foreach (['opening', 'closing'] as $side) {
            $photo = $data["{$side}_photo_attachment_id"] ?? null;
            if ($photo !== null && ! Attachment::query()->where('company_id', $trip->company_id)->whereKey((int) $photo)->exists()) {
                throw new InvalidArgumentException('Photo attachment not found.');
            }
            $entry = $data["{$side}_full_tank_diesel_entry_id"] ?? null;
            if ($entry !== null && ! DieselEntry::query()->where('company_id', $trip->company_id)
                ->where('vehicle_id', $trip->vehicle_id)->where('is_full_tank', true)->whereKey((int) $entry)->exists()) {
                throw new InvalidArgumentException('Full-tank diesel entry not found for this vehicle.');
            }
        }
    }
}
