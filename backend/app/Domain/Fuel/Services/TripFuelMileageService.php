<?php

namespace App\Domain\Fuel\Services;

use App\Domain\Fuel\Enums\FuelMileageMethod;
use App\Domain\Fuel\Enums\MileageCalculationStatus;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Fuel\Models\FuelTankMovement;
use App\Domain\Fuel\Models\TripFuelReading;
use App\Domain\Fuel\Models\TripMileageSnapshot;
use App\Domain\Fuel\Models\VehicleMileageSetting;
use App\Domain\Fuel\Models\VehicleMileageWarning;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Trips\Enums\AllocationScope;
use App\Domain\Trips\Models\Trip;
use App\Models\User;
use App\Support\BusinessDate;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Parent-trip fuel mileage (Phase 6.3). Operational metric only — never posts expense journals.
 * Client preferred measurement method remains pending — no unapproved default imposed.
 */
final class TripFuelMileageService
{
    public const CALCULATION_VERSION = 1;

    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Preview without persisting.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function preview(Trip $trip, array $options = []): array
    {
        return $this->compute($trip, $options);
    }

    /**
     * Persist calculation snapshot (idempotent per trip+version when recalculate=false).
     *
     * @param  array<string, mixed>  $options
     */
    public function calculateAndStore(Trip $trip, User $actor, array $options = []): TripMileageSnapshot
    {
        $this->entitlements->assertFeature((int) $trip->company_id, 'mileage.trip');

        return DB::transaction(function () use ($trip, $actor, $options) {
            $locked = Trip::query()->whereKey($trip->id)->lockForUpdate()->firstOrFail();
            $result = $this->compute($locked, $options);

            $latest = TripMileageSnapshot::query()
                ->where('trip_id', $locked->id)
                ->orderByDesc('calculation_version')
                ->lockForUpdate()
                ->first();

            $version = $latest !== null ? ((int) $latest->calculation_version + 1) : self::CALCULATION_VERSION;
            if (! ($options['force_new_version'] ?? false) && $latest !== null
                && ($options['recalculate'] ?? true) === false) {
                return $latest;
            }

            $snap = TripMileageSnapshot::query()->create([
                'company_id' => $locked->company_id,
                'trip_id' => $locked->id,
                'vehicle_id' => $locked->vehicle_id,
                'calculation_version' => $version,
                'measurement_method' => $result['measurement_method'],
                'calculation_status' => $result['calculation_status'],
                'is_estimated' => $result['is_estimated'],
                'odometer_start_km' => $result['odometer_start_km'],
                'odometer_end_km' => $result['odometer_end_km'],
                'distance_km' => $result['distance_km'],
                'gps_observed_distance_km' => $result['gps_observed_distance_km'],
                'fuel_purchased_litres' => $result['fuel_purchased_litres'],
                'fuel_purchased_amount' => $result['fuel_purchased_amount'],
                'fuel_consumed_litres' => $result['fuel_consumed_litres'],
                'fuel_consumed_known' => $result['fuel_consumed_known'],
                'km_per_litre' => $result['km_per_litre'],
                'purchased_cost_per_km' => $result['purchased_cost_per_km'],
                'expected_km_per_litre' => $result['expected_km_per_litre'],
                'low_mileage_warning' => $result['low_mileage_warning'],
                'data_completeness' => $result['data_completeness'],
                'source_refs' => $result['source_refs'],
                'result' => $result,
                'creates_expense_journal' => false,
                'calculated_by' => $actor->id,
                'calculated_at' => now(),
            ]);

            if ($result['low_mileage_warning'] && ($result['from_verified_measurement'] ?? false)) {
                VehicleMileageWarning::query()->create([
                    'company_id' => $locked->company_id,
                    'vehicle_id' => $locked->vehicle_id,
                    'trip_id' => $locked->id,
                    'trip_mileage_snapshot_id' => $snap->id,
                    'warning_type' => 'low_mileage',
                    'observed_km_per_litre' => $result['km_per_litre'],
                    'threshold_km_per_litre' => $result['low_mileage_threshold'],
                    'status' => 'open',
                    'from_verified_measurement' => true,
                    'evidence' => ['snapshot_id' => $snap->id],
                    'created_by' => $actor->id,
                ]);
            }

            $this->audit->log('mileage.trip.calculated', $actor, (int) $locked->company_id, $snap, [
                'status' => $result['calculation_status'],
                'method' => $result['measurement_method'],
                'creates_expense_journal' => false,
            ]);

            return $snap;
        });
    }

    public function latestForTrip(int $companyId, int $tripId): ?TripMileageSnapshot
    {
        return TripMileageSnapshot::query()
            ->where('company_id', $companyId)
            ->where('trip_id', $tripId)
            ->orderByDesc('calculation_version')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function compute(Trip $trip, array $options = []): array
    {
        if ($trip->vehicle_id === null) {
            return $this->unavailable($trip, 'Trip has no vehicle assigned.', []);
        }

        $odometerStart = $trip->odometer_start !== null ? Money::normalizeQuantity((string) $trip->odometer_start, 1) : null;
        $odometerEnd = $trip->odometer_end !== null ? Money::normalizeQuantity((string) $trip->odometer_end, 1) : null;

        $completeness = [
            'odometer_start' => $odometerStart !== null,
            'odometer_end' => $odometerEnd !== null,
            'opening_tank' => false,
            'closing_tank' => false,
            'diesel_purchases' => false,
        ];

        if ($odometerStart === null || $odometerEnd === null) {
            return $this->baseResult($trip, [
                'calculation_status' => MileageCalculationStatus::Incomplete->value,
                'measurement_method' => $options['method'] ?? null,
                'is_estimated' => false,
                'odometer_start_km' => $odometerStart,
                'odometer_end_km' => $odometerEnd,
                'distance_km' => null,
                'message' => 'Opening and closing odometer required for trip mileage.',
                'data_completeness' => $completeness,
            ]);
        }

        if (bccomp($odometerEnd, $odometerStart, 1) < 0) {
            return $this->baseResult($trip, [
                'calculation_status' => MileageCalculationStatus::Invalid->value,
                'measurement_method' => $options['method'] ?? null,
                'is_estimated' => false,
                'odometer_start_km' => $odometerStart,
                'odometer_end_km' => $odometerEnd,
                'distance_km' => null,
                'message' => 'Invalid odometer chronology: closing less than opening.',
                'data_completeness' => $completeness,
            ]);
        }

        $distance = bcsub($odometerEnd, $odometerStart, 1);
        if (bccomp($distance, '0.0', 1) < 0) {
            throw new InvalidArgumentException('Negative trip distance is not allowed.');
        }

        $purchases = $this->tripPurchases($trip);
        $purchasedLitres = $purchases['litres'];
        $purchasedAmount = $purchases['amount'];
        $completeness['diesel_purchases'] = bccomp($purchasedLitres, '0.000', 3) > 0;

        $reading = TripFuelReading::query()->where('trip_id', $trip->id)->first();
        $method = $this->resolveMethod($trip, $reading, $options);

        // GPS distance stays observational via GpsLocationQueryService; never replaces odometer here.
        $gpsKm = null;

        $settings = $this->activeSettings((int) $trip->company_id, (int) $trip->vehicle_id);
        $expected = $settings?->expected_km_per_litre !== null
            ? Money::normalizeQuantity((string) $settings->expected_km_per_litre, 3)
            : null;
        $threshold = $settings?->low_mileage_threshold_km_per_litre !== null
            ? Money::normalizeQuantity((string) $settings->low_mileage_threshold_km_per_litre, 3)
            : null;

        $sourceRefs = [
            'diesel_entry_ids' => $purchases['ids'],
            'trip_fuel_reading_id' => $reading?->id,
            'odometer_source' => 'trip_odometer',
            'gps_distance_authoritative' => false,
        ];

        if ($method === null) {
            return $this->baseResult($trip, [
                'calculation_status' => MileageCalculationStatus::Incomplete->value,
                'measurement_method' => null,
                'is_estimated' => false,
                'odometer_start_km' => $odometerStart,
                'odometer_end_km' => $odometerEnd,
                'distance_km' => $distance,
                'fuel_purchased_litres' => $purchasedLitres,
                'fuel_purchased_amount' => $purchasedAmount,
                'fuel_consumed_litres' => null,
                'fuel_consumed_known' => false,
                'km_per_litre' => null,
                'gps_observed_distance_km' => $gpsKm,
                'message' => 'No measurement method selected. Client preferred method is pending — no default imposed.',
                'data_completeness' => $completeness,
                'source_refs' => $sourceRefs,
                'expected_km_per_litre' => $expected,
            ]);
        }

        return match ($method) {
            FuelMileageMethod::TankBalance => $this->tankBalance(
                $trip, $reading, $distance, $odometerStart, $odometerEnd,
                $purchasedLitres, $purchasedAmount, $gpsKm, $completeness, $sourceRefs, $expected, $threshold, $settings
            ),
            FuelMileageMethod::FullTankToFullTank => $this->fullTank(
                $trip, $reading, $distance, $odometerStart, $odometerEnd,
                $purchasedLitres, $purchasedAmount, $gpsKm, $completeness, $sourceRefs, $expected, $threshold, $settings
            ),
            FuelMileageMethod::PurchasedFuelEstimate => $this->purchasedEstimate(
                $trip, $distance, $odometerStart, $odometerEnd,
                $purchasedLitres, $purchasedAmount, $gpsKm, $completeness, $sourceRefs, $expected, $threshold, $settings
            ),
        };
    }

    /**
     * @param  array<string, mixed>  $completeness
     * @param  array<string, mixed>  $sourceRefs
     * @return array<string, mixed>
     */
    private function tankBalance(
        Trip $trip,
        ?TripFuelReading $reading,
        string $distance,
        string $odometerStart,
        string $odometerEnd,
        string $purchasedLitres,
        string $purchasedAmount,
        ?string $gpsKm,
        array $completeness,
        array $sourceRefs,
        ?string $expected,
        ?string $threshold,
        ?VehicleMileageSetting $settings,
    ): array {
        $openingKnown = $reading !== null && $reading->opening_tank_known && $reading->opening_tank_litres !== null;
        $closingKnown = $reading !== null && $reading->closing_tank_known && $reading->closing_tank_litres !== null;
        $completeness['opening_tank'] = $openingKnown;
        $completeness['closing_tank'] = $closingKnown;

        if (! $openingKnown || ! $closingKnown) {
            return $this->baseResult($trip, [
                'calculation_status' => MileageCalculationStatus::Incomplete->value,
                'measurement_method' => FuelMileageMethod::TankBalance->value,
                'is_estimated' => false,
                'odometer_start_km' => $odometerStart,
                'odometer_end_km' => $odometerEnd,
                'distance_km' => $distance,
                'fuel_purchased_litres' => $purchasedLitres,
                'fuel_purchased_amount' => $purchasedAmount,
                'fuel_consumed_litres' => null,
                'fuel_consumed_known' => false,
                'km_per_litre' => null,
                'gps_observed_distance_km' => $gpsKm,
                'message' => 'Tank balance requires known opening and closing tank litres (unknown is not treated as zero).',
                'data_completeness' => $completeness,
                'source_refs' => $sourceRefs,
                'expected_km_per_litre' => $expected,
            ]);
        }

        $opening = Money::normalizeQuantity((string) $reading->opening_tank_litres, 3);
        $closing = Money::normalizeQuantity((string) $reading->closing_tank_litres, 3);
        $additions = $purchasedLitres;

        $movements = FuelTankMovement::query()->where('trip_id', $trip->id)->get();
        $transferIn = '0.000';
        $transferOut = '0.000';
        $drain = '0.000';
        foreach ($movements as $m) {
            $litres = Money::normalizeQuantity((string) $m->litres, 3);
            if ($m->movement_type === 'transfer_in') {
                $transferIn = bcadd($transferIn, $litres, 3);
            } elseif ($m->movement_type === 'transfer_out') {
                $transferOut = bcadd($transferOut, $litres, 3);
            } elseif ($m->movement_type === 'drain') {
                $drain = bcadd($drain, $litres, 3);
            }
        }
        $sourceRefs['tank_movement_ids'] = $movements->pluck('id')->all();
        $sourceRefs['non_driving_fuel'] = [
            'transfer_in' => $transferIn,
            'transfer_out' => $transferOut,
            'drain' => $drain,
        ];

        // Consumed = opening + eligible additions + transfer_in - transfer_out - drain - closing
        $consumed = bcadd($opening, $additions, 3);
        $consumed = bcadd($consumed, $transferIn, 3);
        $consumed = bcsub($consumed, $transferOut, 3);
        $consumed = bcsub($consumed, $drain, 3);
        $consumed = bcsub($consumed, $closing, 3);

        if (bccomp($consumed, '0.000', 3) < 0) {
            return $this->baseResult($trip, [
                'calculation_status' => MileageCalculationStatus::Invalid->value,
                'measurement_method' => FuelMileageMethod::TankBalance->value,
                'is_estimated' => false,
                'odometer_start_km' => $odometerStart,
                'odometer_end_km' => $odometerEnd,
                'distance_km' => $distance,
                'fuel_purchased_litres' => $purchasedLitres,
                'fuel_purchased_amount' => $purchasedAmount,
                'fuel_consumed_litres' => bcadd($consumed, '0', 3),
                'fuel_consumed_known' => true,
                'km_per_litre' => null,
                'gps_observed_distance_km' => $gpsKm,
                'message' => 'Negative fuel consumption is invalid.',
                'data_completeness' => $completeness,
                'source_refs' => $sourceRefs,
                'expected_km_per_litre' => $expected,
            ]);
        }

        if (bccomp($consumed, '0.000', 3) === 0) {
            return $this->baseResult($trip, [
                'calculation_status' => MileageCalculationStatus::Invalid->value,
                'measurement_method' => FuelMileageMethod::TankBalance->value,
                'is_estimated' => false,
                'odometer_start_km' => $odometerStart,
                'odometer_end_km' => $odometerEnd,
                'distance_km' => $distance,
                'fuel_purchased_litres' => $purchasedLitres,
                'fuel_purchased_amount' => $purchasedAmount,
                'fuel_consumed_litres' => '0.000',
                'fuel_consumed_known' => true,
                'km_per_litre' => null,
                'gps_observed_distance_km' => $gpsKm,
                'message' => 'Zero fuel consumption — mileage not calculated (divide-by-zero prevented). Distinguishes zero from unknown.',
                'data_completeness' => $completeness,
                'source_refs' => $sourceRefs,
                'expected_km_per_litre' => $expected,
            ]);
        }

        $kmpl = Money::divide($distance, $consumed, 3);

        return $this->finalizeActual(
            $trip, FuelMileageMethod::TankBalance, $odometerStart, $odometerEnd, $distance,
            $purchasedLitres, $purchasedAmount, $consumed, $kmpl, $gpsKm, $completeness, $sourceRefs,
            $expected, $threshold, $settings
        );
    }

    /**
     * @param  array<string, mixed>  $completeness
     * @param  array<string, mixed>  $sourceRefs
     * @return array<string, mixed>
     */
    private function fullTank(
        Trip $trip,
        ?TripFuelReading $reading,
        string $distance,
        string $odometerStart,
        string $odometerEnd,
        string $purchasedLitres,
        string $purchasedAmount,
        ?string $gpsKm,
        array $completeness,
        array $sourceRefs,
        ?string $expected,
        ?string $threshold,
        ?VehicleMileageSetting $settings,
    ): array {
        $openId = $reading?->opening_full_tank_diesel_entry_id;
        $closeId = $reading?->closing_full_tank_diesel_entry_id;
        if ($openId === null || $closeId === null) {
            return $this->baseResult($trip, [
                'calculation_status' => MileageCalculationStatus::Incomplete->value,
                'measurement_method' => FuelMileageMethod::FullTankToFullTank->value,
                'is_estimated' => false,
                'odometer_start_km' => $odometerStart,
                'odometer_end_km' => $odometerEnd,
                'distance_km' => $distance,
                'fuel_purchased_litres' => $purchasedLitres,
                'fuel_purchased_amount' => $purchasedAmount,
                'fuel_consumed_litres' => null,
                'fuel_consumed_known' => false,
                'km_per_litre' => null,
                'gps_observed_distance_km' => $gpsKm,
                'message' => 'Full-tank method requires verified opening and closing full-tank diesel entries.',
                'data_completeness' => $completeness,
                'source_refs' => $sourceRefs,
                'expected_km_per_litre' => $expected,
            ]);
        }

        $from = DieselEntry::query()->where('company_id', $trip->company_id)->whereKey($openId)->first();
        $to = DieselEntry::query()->where('company_id', $trip->company_id)->whereKey($closeId)->first();
        if ($from === null || $to === null || ! $from->is_full_tank || ! $to->is_full_tank) {
            return $this->baseResult($trip, [
                'calculation_status' => MileageCalculationStatus::Invalid->value,
                'measurement_method' => FuelMileageMethod::FullTankToFullTank->value,
                'is_estimated' => false,
                'odometer_start_km' => $odometerStart,
                'odometer_end_km' => $odometerEnd,
                'distance_km' => $distance,
                'message' => 'Full-tank boundaries must be verified full-tank diesel entries.',
                'data_completeness' => $completeness,
                'source_refs' => $sourceRefs,
                'expected_km_per_litre' => $expected,
            ]);
        }

        // Boundaries must correspond to the trip — do not label as trip mileage otherwise.
        $fromOdo = Money::normalizeQuantity((string) $from->odometer_reading, 1);
        $toOdo = Money::normalizeQuantity((string) $to->odometer_reading, 1);
        $aligned = bccomp($fromOdo, $odometerStart, 1) === 0 && bccomp($toOdo, $odometerEnd, 1) === 0;
        if (! $aligned) {
            return $this->baseResult($trip, [
                'calculation_status' => MileageCalculationStatus::Unavailable->value,
                'measurement_method' => FuelMileageMethod::FullTankToFullTank->value,
                'is_estimated' => false,
                'odometer_start_km' => $odometerStart,
                'odometer_end_km' => $odometerEnd,
                'distance_km' => $distance,
                'fuel_purchased_litres' => $purchasedLitres,
                'fuel_purchased_amount' => $purchasedAmount,
                'fuel_consumed_litres' => null,
                'fuel_consumed_known' => false,
                'km_per_litre' => null,
                'gps_observed_distance_km' => $gpsKm,
                'message' => 'Full-tank interval is not aligned to trip odometer boundaries; not labeled as trip mileage.',
                'data_completeness' => $completeness,
                'source_refs' => array_merge($sourceRefs, [
                    'opening_full_tank_entry_id' => $from->id,
                    'closing_full_tank_entry_id' => $to->id,
                    'interval_odometer_start' => $fromOdo,
                    'interval_odometer_end' => $toOdo,
                ]),
                'expected_km_per_litre' => $expected,
            ]);
        }

        // Litres after opening refill through and including closing refill (exclude opening refill).
        $included = DieselEntry::query()
            ->where('vehicle_id', $trip->vehicle_id)
            ->where(function ($q) use ($from): void {
                $q->where('filled_at', '>', $from->filled_at)
                    ->orWhere(function ($same) use ($from): void {
                        $same->where('filled_at', $from->filled_at)->where('id', '>', $from->id);
                    });
            })
            ->where(function ($q) use ($to): void {
                $q->where('filled_at', '<', $to->filled_at)
                    ->orWhere(function ($same) use ($to): void {
                        $same->where('filled_at', $to->filled_at)->where('id', '<=', $to->id);
                    });
            })
            ->where(function ($q): void {
                $q->whereNull('fuel_movement_kind')->orWhere('fuel_movement_kind', 'purchase');
            })
            ->orderBy('filled_at')
            ->orderBy('id')
            ->get();

        $consumed = '0.000';
        foreach ($included as $entry) {
            $consumed = bcadd($consumed, Money::normalizeQuantity((string) $entry->litres, 3), 3);
        }
        $sourceRefs['entries_included'] = $included->pluck('id')->all();
        $sourceRefs['opening_refill_excluded'] = $from->id;

        if (bccomp($consumed, '0.000', 3) <= 0) {
            return $this->baseResult($trip, [
                'calculation_status' => MileageCalculationStatus::Invalid->value,
                'measurement_method' => FuelMileageMethod::FullTankToFullTank->value,
                'is_estimated' => false,
                'odometer_start_km' => $odometerStart,
                'odometer_end_km' => $odometerEnd,
                'distance_km' => $distance,
                'fuel_consumed_litres' => $consumed,
                'fuel_consumed_known' => true,
                'km_per_litre' => null,
                'message' => 'Full-tank consumption interval has zero eligible litres.',
                'data_completeness' => $completeness,
                'source_refs' => $sourceRefs,
                'expected_km_per_litre' => $expected,
            ]);
        }

        $kmpl = Money::divide($distance, $consumed, 3);

        return $this->finalizeActual(
            $trip, FuelMileageMethod::FullTankToFullTank, $odometerStart, $odometerEnd, $distance,
            $purchasedLitres, $purchasedAmount, $consumed, $kmpl, $gpsKm, $completeness, $sourceRefs,
            $expected, $threshold, $settings
        );
    }

    /**
     * @param  array<string, mixed>  $completeness
     * @param  array<string, mixed>  $sourceRefs
     * @return array<string, mixed>
     */
    private function purchasedEstimate(
        Trip $trip,
        string $distance,
        string $odometerStart,
        string $odometerEnd,
        string $purchasedLitres,
        string $purchasedAmount,
        ?string $gpsKm,
        array $completeness,
        array $sourceRefs,
        ?string $expected,
        ?string $threshold,
        ?VehicleMileageSetting $settings,
    ): array {
        if (bccomp($purchasedLitres, '0.000', 3) <= 0) {
            return $this->baseResult($trip, [
                'calculation_status' => MileageCalculationStatus::Incomplete->value,
                'measurement_method' => FuelMileageMethod::PurchasedFuelEstimate->value,
                'is_estimated' => true,
                'odometer_start_km' => $odometerStart,
                'odometer_end_km' => $odometerEnd,
                'distance_km' => $distance,
                'fuel_purchased_litres' => $purchasedLitres,
                'fuel_purchased_amount' => $purchasedAmount,
                'fuel_consumed_litres' => null,
                'fuel_consumed_known' => false,
                'km_per_litre' => null,
                'gps_observed_distance_km' => $gpsKm,
                'message' => 'Purchased-fuel estimate requires diesel purchases during the trip. Result would be estimated, not actual consumption.',
                'data_completeness' => $completeness,
                'source_refs' => $sourceRefs,
                'expected_km_per_litre' => $expected,
            ]);
        }

        $kmpl = Money::divide($distance, $purchasedLitres, 3);
        $costPerKm = bccomp($distance, '0.0', 1) > 0
            ? Money::divide($purchasedAmount, $distance, 4)
            : null;

        return $this->baseResult($trip, [
            'calculation_status' => MileageCalculationStatus::Estimated->value,
            'measurement_method' => FuelMileageMethod::PurchasedFuelEstimate->value,
            'is_estimated' => true,
            'odometer_start_km' => $odometerStart,
            'odometer_end_km' => $odometerEnd,
            'distance_km' => $distance,
            'fuel_purchased_litres' => $purchasedLitres,
            'fuel_purchased_amount' => $purchasedAmount,
            'fuel_consumed_litres' => null,
            'fuel_consumed_known' => false,
            'km_per_litre' => $kmpl,
            'purchased_cost_per_km' => $costPerKm,
            'gps_observed_distance_km' => $gpsKm,
            'message' => 'Estimated KM/L = distance / fuel purchased during trip. Not actual consumption.',
            'label' => 'estimated_purchased_fuel_km_per_litre',
            'data_completeness' => $completeness,
            'source_refs' => $sourceRefs,
            'expected_km_per_litre' => $expected,
            'low_mileage_warning' => false, // never warn from estimated as if verified
            'from_verified_measurement' => false,
            'low_mileage_threshold' => $threshold,
        ]);
    }

    /**
     * @param  array<string, mixed>  $completeness
     * @param  array<string, mixed>  $sourceRefs
     * @return array<string, mixed>
     */
    private function finalizeActual(
        Trip $trip,
        FuelMileageMethod $method,
        string $odometerStart,
        string $odometerEnd,
        string $distance,
        string $purchasedLitres,
        string $purchasedAmount,
        string $consumed,
        string $kmpl,
        ?string $gpsKm,
        array $completeness,
        array $sourceRefs,
        ?string $expected,
        ?string $threshold,
        ?VehicleMileageSetting $settings,
    ): array {
        $costPerKm = bccomp($distance, '0.0', 1) > 0
            ? Money::divide($purchasedAmount, $distance, 4)
            : null;

        $warn = false;
        $verified = true;
        if ($settings?->warnings_enabled && $threshold !== null && bccomp($kmpl, $threshold, 3) < 0) {
            $warn = true;
        }

        return $this->baseResult($trip, [
            'calculation_status' => MileageCalculationStatus::Complete->value,
            'measurement_method' => $method->value,
            'is_estimated' => false,
            'odometer_start_km' => $odometerStart,
            'odometer_end_km' => $odometerEnd,
            'distance_km' => $distance,
            'fuel_purchased_litres' => $purchasedLitres,
            'fuel_purchased_amount' => $purchasedAmount,
            'fuel_consumed_litres' => Money::normalizeQuantity($consumed, 3),
            'fuel_consumed_known' => true,
            'km_per_litre' => $kmpl,
            'purchased_cost_per_km' => $costPerKm,
            'consumed_cost_per_km' => null, // no approved inventory valuation method
            'consumed_cost_per_km_note' => 'Consumed-fuel cost/KM requires approved valuation method — not invented in Phase 6.3.',
            'gps_observed_distance_km' => $gpsKm,
            'message' => 'Actual trip mileage from '.$method->value.'.',
            'label' => 'actual_km_per_litre',
            'data_completeness' => $completeness,
            'source_refs' => $sourceRefs,
            'expected_km_per_litre' => $expected,
            'low_mileage_warning' => $warn,
            'from_verified_measurement' => $verified,
            'low_mileage_threshold' => $threshold,
            'creates_expense_journal' => false,
        ]);
    }

    /**
     * @return array{litres: string, amount: string, ids: list<int>}
     */
    private function tripPurchases(Trip $trip): array
    {
        $rows = DieselEntry::query()
            ->where('trip_id', $trip->id)
            ->where(function ($q): void {
                $q->whereNull('allocation_scope')
                    ->orWhere('allocation_scope', AllocationScope::Trip->value);
            })
            ->where(function ($q): void {
                $q->whereNull('fuel_movement_kind')->orWhere('fuel_movement_kind', 'purchase');
            })
            ->orderBy('id')
            ->get();

        $litres = '0.000';
        $amount = '0.00';
        foreach ($rows as $row) {
            $litres = bcadd($litres, Money::normalizeQuantity((string) $row->litres, 3), 3);
            $amount = Money::add($amount, Money::toApiString((string) $row->amount));
        }

        return [
            'litres' => Money::normalizeQuantity($litres, 3),
            'amount' => $amount,
            'ids' => $rows->pluck('id')->map(fn ($id) => (int) $id)->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function resolveMethod(Trip $trip, ?TripFuelReading $reading, array $options): ?FuelMileageMethod
    {
        $raw = $options['method'] ?? null;
        if (($raw === null || $raw === '') && $reading !== null) {
            $raw = $reading->requested_method;
        }
        if ($raw === null || $raw === '') {
            $settings = $this->activeSettings((int) $trip->company_id, (int) $trip->vehicle_id);
            $raw = $settings !== null ? $settings->preferred_method : null;
        }
        if ($raw === null || $raw === '') {
            return null;
        }

        return FuelMileageMethod::tryFrom((string) $raw);
    }

    private function activeSettings(int $companyId, int $vehicleId): ?VehicleMileageSetting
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
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function unavailable(Trip $trip, string $message, array $extra): array
    {
        return $this->baseResult($trip, array_merge([
            'calculation_status' => MileageCalculationStatus::Unavailable->value,
            'measurement_method' => null,
            'is_estimated' => false,
            'message' => $message,
        ], $extra));
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function baseResult(Trip $trip, array $fields): array
    {
        return array_merge([
            'trip_id' => $trip->id,
            'vehicle_id' => $trip->vehicle_id,
            'calculation_version' => self::CALCULATION_VERSION,
            'measurement_method' => null,
            'calculation_status' => MileageCalculationStatus::Unavailable->value,
            'is_estimated' => false,
            'odometer_start_km' => null,
            'odometer_end_km' => null,
            'distance_km' => null,
            'gps_observed_distance_km' => null,
            'fuel_purchased_litres' => null,
            'fuel_purchased_amount' => null,
            'fuel_consumed_litres' => null,
            'fuel_consumed_known' => false,
            'km_per_litre' => null,
            'purchased_cost_per_km' => null,
            'expected_km_per_litre' => null,
            'low_mileage_warning' => false,
            'from_verified_measurement' => false,
            'low_mileage_threshold' => null,
            'data_completeness' => [],
            'source_refs' => [],
            'creates_expense_journal' => false,
            'accounting_note' => 'Mileage is an operational metric. Calculating consumed litres does not create expense journals.',
            'cross_month_allocation_policy' => 'pending',
            'parent_trip_scope' => true,
            'load_count_excluded_from_mileage_split' => true,
        ], $fields);
    }
}
