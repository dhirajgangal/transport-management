<?php

namespace App\Domain\Trips\Services;

use App\Domain\Fleet\Models\Location;
use App\Domain\Fleet\Models\Material;
use App\Domain\Parties\Models\Party;
use App\Domain\Shared\Support\Money;
use App\Domain\Trips\Enums\FreightBasis;
use App\Domain\Trips\Enums\LoadPaymentStatus;
use App\Domain\Trips\Enums\TripStatus;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripLoad;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class TripLoadService
{
    public function __construct(
        private readonly FreightQuoteService $freightQuotes,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Trip $trip, array $data, User $actor): TripLoad
    {
        $this->assertMutable($trip);

        return DB::transaction(function () use ($trip, $data, $actor) {
            $locked = Trip::query()->whereKey($trip->id)->lockForUpdate()->firstOrFail();
            $sequence = (int) ($data['sequence'] ?? ((int) TripLoad::query()
                ->where('trip_id', $locked->id)
                ->max('sequence')) + 1);

            if (TripLoad::query()->where('trip_id', $locked->id)->where('sequence', $sequence)->exists()) {
                throw new InvalidArgumentException('Load sequence already exists on this trip.');
            }

            $isEmptyTravel = (bool) ($data['is_empty_travel'] ?? false);

            $hasFreightAmount = array_key_exists('freight_amount', $data)
                && $data['freight_amount'] !== null
                && $data['freight_amount'] !== '';
            $hasRateBasis = ! empty($data['rate'])
                || in_array(($data['freight_basis'] ?? null), [
                    FreightBasis::QuantityRate->value,
                    FreightBasis::DistanceRate->value,
                ], true);

            if ($isEmptyTravel) {
                // Empty travel segments earn no freight (ADR-034).
                $freightAmount = '0.00';
                $freightBasis = FreightBasis::Fixed->value;
                $freightIsSet = true; // explicit zero — not "missing"
            } elseif ($hasFreightAmount || $hasRateBasis) {
                $quote = $this->freightQuotes->quote([
                    'freight_basis' => $data['freight_basis'] ?? FreightBasis::Fixed->value,
                    'freight_amount' => $data['freight_amount'] ?? null,
                    'quantity' => $data['quantity'] ?? null,
                    'rate' => $data['rate'] ?? null,
                    'distance_km' => $data['distance_km'] ?? null,
                ]);
                $freightAmount = $quote['freight_amount'];
                $freightBasis = $quote['freight_basis'];
                $freightIsSet = true;
            } else {
                // Optional freight missing (ADR-033): store 0 with freight_amount_is_set=false → API null.
                $freightAmount = '0.00';
                $freightBasis = FreightBasis::Fixed->value;
                $freightIsSet = false;
            }

            $party = isset($data['party_id']) ? Party::query()->findOrFail((int) $data['party_id']) : null;
            $material = isset($data['material_id']) ? Material::query()->find((int) $data['material_id']) : null;
            $origin = isset($data['origin_location_id'])
                ? Location::query()->findOrFail((int) $data['origin_location_id'])
                : null;
            $destination = isset($data['destination_location_id'])
                ? Location::query()->findOrFail((int) $data['destination_location_id'])
                : null;

            $load = TripLoad::query()->create([
                'company_id' => $locked->company_id,
                'trip_id' => $locked->id,
                'sequence' => $sequence,
                'origin_location_id' => $origin?->id,
                'destination_location_id' => $destination?->id,
                'origin_name_snapshot' => $data['origin_name_snapshot'] ?? $origin?->name,
                'destination_name_snapshot' => $data['destination_name_snapshot'] ?? $destination?->name,
                'party_id' => $party?->id,
                'material_id' => $material?->id,
                'party_name_snapshot' => $party?->name,
                'material_name_snapshot' => $material?->name,
                'quantity' => isset($data['quantity']) ? Money::normalizeQuantity((string) $data['quantity']) : null,
                'estimated_weight' => isset($data['estimated_weight'])
                    ? Money::normalizeQuantity((string) $data['estimated_weight'])
                    : null,
                'estimated_weight_unit' => $data['estimated_weight_unit'] ?? null,
                'unit' => $data['unit'] ?? null,
                'freight_basis' => $freightBasis,
                'rate' => isset($data['rate']) ? number_format((float) $data['rate'], 4, '.', '') : null,
                'distance_km' => isset($data['distance_km']) ? number_format((float) $data['distance_km'], 1, '.', '') : null,
                'freight_amount' => $freightAmount,
                'freight_amount_is_set' => $freightIsSet,
                'payment_status' => $data['payment_status'] ?? LoadPaymentStatus::Pending->value,
                'payment_method' => $data['payment_method'] ?? null,
                'loading_details' => $data['loading_details'] ?? null,
                'unloading_details' => $data['unloading_details'] ?? null,
                'loading_date' => $data['loading_date'] ?? null,
                'unloading_date' => $data['unloading_date'] ?? null,
                'is_legacy_single_load' => (bool) ($data['is_legacy_single_load'] ?? false),
                'is_empty_travel' => $isEmptyTravel,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->syncTripFreight($locked, $actor);

            return $load->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(TripLoad $load, array $data, User $actor): TripLoad
    {
        $trip = Trip::query()->findOrFail($load->trip_id);
        $this->assertMutable($trip);

        return DB::transaction(function () use ($load, $data, $actor, $trip) {
            $lockedTrip = Trip::query()->whereKey($trip->id)->lockForUpdate()->firstOrFail();
            $locked = TripLoad::query()->whereKey($load->id)->lockForUpdate()->firstOrFail();

            $isEmptyTravel = array_key_exists('is_empty_travel', $data)
                ? (bool) $data['is_empty_travel']
                : (bool) $locked->is_empty_travel;

            $freightProvided = array_key_exists('freight_amount', $data)
                || array_key_exists('rate', $data)
                || array_key_exists('freight_basis', $data);

            $basis = (string) ($data['freight_basis'] ?? $locked->freight_basis->value);
            $quoteInput = [
                'freight_basis' => $basis,
                'freight_amount' => $data['freight_amount'] ?? (string) $locked->freight_amount,
                'quantity' => $data['quantity'] ?? ($locked->quantity !== null ? (string) $locked->quantity : null),
                'rate' => $data['rate'] ?? ($locked->rate !== null ? (string) $locked->rate : null),
                'distance_km' => $data['distance_km'] ?? ($locked->distance_km !== null ? (string) $locked->distance_km : null),
            ];

            if ($isEmptyTravel) {
                $quote = [
                    'freight_basis' => FreightBasis::Fixed->value,
                    'freight_amount' => '0.00',
                ];
                $freightIsSet = true;
            } elseif ($freightProvided || $locked->freight_amount_is_set) {
                $quote = $this->freightQuotes->quote($quoteInput);
                $freightIsSet = true;
            } else {
                $quote = [
                    'freight_basis' => FreightBasis::Fixed->value,
                    'freight_amount' => '0.00',
                ];
                $freightIsSet = false;
            }

            if (array_key_exists('party_id', $data)) {
                $party = $data['party_id'] !== null ? Party::query()->findOrFail((int) $data['party_id']) : null;
                $locked->party_id = $party?->id;
                $locked->party_name_snapshot = $party?->name;
            }

            if (array_key_exists('material_id', $data)) {
                $material = $data['material_id'] !== null ? Material::query()->find((int) $data['material_id']) : null;
                $locked->material_id = $material?->id;
                $locked->material_name_snapshot = $material?->name;
            }

            if (array_key_exists('origin_location_id', $data)) {
                $origin = $data['origin_location_id'] !== null
                    ? Location::query()->findOrFail((int) $data['origin_location_id'])
                    : null;
                $locked->origin_location_id = $origin?->id;
                $locked->origin_name_snapshot = $data['origin_name_snapshot'] ?? $origin?->name;
            } elseif (array_key_exists('origin_name_snapshot', $data)) {
                $locked->origin_name_snapshot = $data['origin_name_snapshot'];
            }

            if (array_key_exists('destination_location_id', $data)) {
                $destination = $data['destination_location_id'] !== null
                    ? Location::query()->findOrFail((int) $data['destination_location_id'])
                    : null;
                $locked->destination_location_id = $destination?->id;
                $locked->destination_name_snapshot = $data['destination_name_snapshot'] ?? $destination?->name;
            } elseif (array_key_exists('destination_name_snapshot', $data)) {
                $locked->destination_name_snapshot = $data['destination_name_snapshot'];
            }

            foreach ([
                'unit',
                'payment_method',
                'loading_details',
                'unloading_details',
                'loading_date',
                'unloading_date',
                'notes',
                'payment_status',
            ] as $field) {
                if (array_key_exists($field, $data)) {
                    $locked->{$field} = $data[$field];
                }
            }

            $updates = [
                'freight_basis' => FreightBasis::from($quote['freight_basis']),
                'freight_amount' => $quote['freight_amount'],
                'freight_amount_is_set' => $isEmptyTravel
                    || $freightIsSet
                    || (array_key_exists('freight_amount', $data) && $data['freight_amount'] !== null),
                'is_empty_travel' => $isEmptyTravel,
                'updated_by' => $actor->id,
            ];

            if (array_key_exists('quantity', $data)) {
                $updates['quantity'] = $data['quantity'] !== null
                    ? Money::normalizeQuantity((string) $data['quantity'])
                    : null;
            }
            if (array_key_exists('rate', $data)) {
                $updates['rate'] = $data['rate'] !== null
                    ? number_format((float) $data['rate'], 4, '.', '')
                    : null;
            }
            if (array_key_exists('distance_km', $data)) {
                $updates['distance_km'] = $data['distance_km'] !== null
                    ? number_format((float) $data['distance_km'], 1, '.', '')
                    : null;
            }
            if (array_key_exists('estimated_weight', $data)) {
                $updates['estimated_weight'] = $data['estimated_weight'] !== null
                    ? Money::normalizeQuantity((string) $data['estimated_weight'], 3)
                    : null;
            }

            $locked->fill($updates)->save();

            $this->syncTripFreight($lockedTrip, $actor);

            return $locked->fresh();
        });
    }

    public function delete(TripLoad $load, User $actor): void
    {
        $trip = Trip::query()->findOrFail($load->trip_id);
        $this->assertMutable($trip);

        DB::transaction(function () use ($load, $actor, $trip): void {
            $lockedTrip = Trip::query()->whereKey($trip->id)->lockForUpdate()->firstOrFail();
            $count = TripLoad::query()->where('trip_id', $lockedTrip->id)->count();
            if ($count <= 1) {
                throw new InvalidArgumentException('A trip must retain at least one load. Update the load instead.');
            }

            $load->delete();
            $this->syncTripFreight($lockedTrip, $actor);
        });
    }

    public function syncTripFreight(Trip $trip, ?User $actor = null): void
    {
        // Sum applicable freights only — empty travel and unset freight contribute 0 (ADR-034).
        $sum = TripLoad::query()
            ->where('trip_id', $trip->id)
            ->where('is_empty_travel', false)
            ->where('freight_amount_is_set', true)
            ->sum('freight_amount');
        $trip->freight_amount = Money::toApiString($sum);
        $trip->legacy_freight_mode = TripLoad::query()
            ->where('trip_id', $trip->id)
            ->where('is_legacy_single_load', true)
            ->exists()
            && TripLoad::query()->where('trip_id', $trip->id)->count() === 1;

        if ($actor !== null) {
            $trip->updated_by = $actor->id;
        }

        // Keep compatibility party_id as first load party when loads exist.
        $first = TripLoad::query()->where('trip_id', $trip->id)->orderBy('sequence')->first();
        if ($first !== null) {
            $trip->party_id = $first->party_id;
            $trip->party_name_snapshot = $first->party_name_snapshot;
        }

        $trip->save();
    }

    /**
     * Backfill one legacy load per trip that has no loads yet.
     */
    public function backfillLegacyLoad(Trip $trip, ?User $actor = null): ?TripLoad
    {
        if (TripLoad::query()->where('trip_id', $trip->id)->exists()) {
            return null;
        }

        return $this->create($trip, [
            'sequence' => 1,
            'origin_location_id' => $trip->origin_location_id,
            'destination_location_id' => $trip->destination_location_id,
            'party_id' => $trip->party_id,
            'material_id' => $trip->material_id,
            'quantity' => $trip->material_quantity !== null ? (string) $trip->material_quantity : null,
            'unit' => $trip->material_unit,
            'freight_basis' => FreightBasis::Fixed->value,
            'freight_amount' => Money::toApiString($trip->freight_amount ?? '0'),
            'payment_method' => $trip->payment_method,
            'loading_details' => $trip->loading_details,
            'unloading_details' => $trip->unloading_details,
            'is_legacy_single_load' => true,
        ], $actor ?? User::query()->findOrFail($trip->created_by ?? $trip->updated_by));
    }

    private function assertMutable(Trip $trip): void
    {
        if ($trip->status === TripStatus::Verified || $trip->status === TripStatus::Cancelled) {
            throw new InvalidArgumentException('Cannot modify loads on terminal trips.');
        }
    }
}
