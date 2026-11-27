<?php

namespace App\Http\Resources\Operations;

use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\FieldVisibility;
use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Models\TripLoad;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TripLoad
 */
class TripLoadResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $payload = [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'trip_id' => $this->trip_id,
            'sequence' => $this->sequence,
            'origin_location_id' => $this->origin_location_id,
            'destination_location_id' => $this->destination_location_id,
            'origin_name_snapshot' => $this->origin_name_snapshot,
            'destination_name_snapshot' => $this->destination_name_snapshot,
            'party_id' => $this->party_id,
            'material_id' => $this->material_id,
            'party_name_snapshot' => $this->party_name_snapshot,
            'material_name_snapshot' => $this->material_name_snapshot,
            'quantity' => $this->quantity !== null ? (string) $this->quantity : null,
            'estimated_weight' => $this->estimated_weight !== null ? (string) $this->estimated_weight : null,
            'estimated_weight_unit' => $this->estimated_weight_unit,
            'unit' => $this->unit,
            'freight_basis' => EnumValue::toString($this->freight_basis),
            'rate' => $this->rate !== null ? (string) $this->rate : null,
            'distance_km' => $this->distance_km !== null ? (string) $this->distance_km : null,
            // ADR-033: missing freight is null; explicit zero is "0.00".
            'freight_amount' => $this->freight_amount_is_set
                ? Money::toApiString($this->freight_amount ?? '0')
                : null,
            'freight_amount_is_set' => (bool) $this->freight_amount_is_set,
            'payment_status' => EnumValue::toString($this->payment_status),
            'payment_method' => $this->payment_method,
            'loading_details' => $this->loading_details,
            'unloading_details' => $this->unloading_details,
            'loading_date' => DateValue::toDateString($this->loading_date),
            'unloading_date' => DateValue::toDateString($this->unloading_date),
            'is_legacy_single_load' => (bool) $this->is_legacy_single_load,
            'is_empty_travel' => (bool) $this->is_empty_travel,
            'notes' => $this->notes,
        ];

        $role = $request->attributes->get('tenant_role')
            ?? app(TenantContext::class)->role();

        $freightAmount = $payload['freight_amount'];
        $freightSet = $payload['freight_amount_is_set'];
        $estimatedWeight = $payload['estimated_weight'];

        $filtered = FieldVisibility::filter($payload, is_string($role) ? $role : null);

        // ADR-033: drivers may see/echo optional freight + weight on own trip loads only.
        // Trip-level freight aggregates and profit remain stripped via TripResource / profit endpoints.
        if ($role === TenantRole::Driver->value) {
            $filtered['freight_amount'] = $freightAmount;
            $filtered['freight_amount_is_set'] = $freightSet;
            $filtered['estimated_weight'] = $estimatedWeight;
            $filtered['estimated_weight_unit'] = $payload['estimated_weight_unit'];
        }

        return $filtered;
    }
}
