<?php

namespace App\Domain\Fuel\Services;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fuel\Enums\FuelMileageMethod;
use App\Domain\Fuel\Models\VehicleMileageSetting;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use App\Support\BusinessDate;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class VehicleMileageConfigService
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function upsert(int $companyId, int $vehicleId, array $data, User $actor): VehicleMileageSetting
    {
        $this->entitlements->assertFeature($companyId, 'mileage.trip');
        Vehicle::query()->where('company_id', $companyId)->whereKey($vehicleId)->firstOrFail();

        $method = $data['preferred_method'] ?? null;
        if ($method !== null && $method !== '' && FuelMileageMethod::tryFrom((string) $method) === null) {
            throw new InvalidArgumentException('Invalid preferred mileage method.');
        }

        return DB::transaction(function () use ($companyId, $vehicleId, $data, $actor, $method) {
            $effectiveFrom = $data['effective_from'] ?? BusinessDate::today();

            // Close prior open-ended setting when starting a new effective date.
            VehicleMileageSetting::query()
                ->where('company_id', $companyId)
                ->where('vehicle_id', $vehicleId)
                ->whereNull('effective_to')
                ->where('effective_from', '<', $effectiveFrom)
                ->update([
                    'effective_to' => date('Y-m-d', strtotime($effectiveFrom.' -1 day')),
                    'updated_by' => $actor->id,
                ]);

            $row = VehicleMileageSetting::query()->updateOrCreate(
                [
                    'company_id' => $companyId,
                    'vehicle_id' => $vehicleId,
                    'effective_from' => $effectiveFrom,
                ],
                [
                    'preferred_method' => $method !== '' ? $method : null,
                    'expected_km_per_litre' => isset($data['expected_km_per_litre'])
                        ? Money::normalizeQuantity((string) $data['expected_km_per_litre'], 3)
                        : null,
                    'low_mileage_threshold_km_per_litre' => isset($data['low_mileage_threshold_km_per_litre'])
                        ? Money::normalizeQuantity((string) $data['low_mileage_threshold_km_per_litre'], 3)
                        : null,
                    'tank_capacity_litres' => isset($data['tank_capacity_litres'])
                        ? Money::normalizeQuantity((string) $data['tank_capacity_litres'], 3)
                        : null,
                    'warnings_enabled' => (bool) ($data['warnings_enabled'] ?? false),
                    'effective_to' => $data['effective_to'] ?? null,
                    'meta' => $data['meta'] ?? null,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ],
            );

            $this->audit->log('mileage.vehicle_settings.upserted', $actor, $companyId, $row, [
                'preferred_method' => $row->preferred_method,
            ]);

            return $row->fresh();
        });
    }

    public function current(int $companyId, int $vehicleId): ?VehicleMileageSetting
    {
        $today = BusinessDate::today();

        return VehicleMileageSetting::query()
            ->where('company_id', $companyId)
            ->where('vehicle_id', $vehicleId)
            ->where(function ($q) use ($today): void {
                $q->whereNull('effective_from')->orWhere('effective_from', '<=', $today);
            })
            ->where(function ($q) use ($today): void {
                $q->whereNull('effective_to')->orWhere('effective_to', '>=', $today);
            })
            ->orderByDesc('effective_from')
            ->first();
    }
}
