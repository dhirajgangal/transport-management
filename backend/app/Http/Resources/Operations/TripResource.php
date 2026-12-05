<?php

namespace App\Http\Resources\Operations;

use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\FieldVisibility;
use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Models\Trip;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Trip
 */
class TripResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $payload = [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'client_uuid' => $this->client_uuid,
            'trip_number' => $this->trip_number,
            'status' => EnumValue::toString($this->status),
            'branch_id' => $this->branch_id,
            'vehicle_id' => $this->vehicle_id,
            'driver_id' => $this->driver_id,
            'party_id' => $this->party_id,
            'route_id' => $this->route_id,
            'material_id' => $this->material_id,
            'origin_location_id' => $this->origin_location_id,
            'destination_location_id' => $this->destination_location_id,
            'vehicle_registration_snapshot' => $this->vehicle_registration_snapshot,
            'driver_name_snapshot' => $this->driver_name_snapshot,
            'party_name_snapshot' => $this->party_name_snapshot,
            'route_name_snapshot' => $this->route_name_snapshot,
            'material_name_snapshot' => $this->material_name_snapshot,
            'material_quantity' => $this->material_quantity !== null ? (string) $this->material_quantity : null,
            'material_unit' => $this->material_unit,
            'origin_name_snapshot' => $this->origin_name_snapshot,
            'destination_name_snapshot' => $this->destination_name_snapshot,
            'planned_start_date' => DateValue::toDateString($this->planned_start_date),
            'planned_end_date' => DateValue::toDateString($this->planned_end_date),
            'assigned_at' => DateValue::toIso8601($this->assigned_at),
            'started_at' => DateValue::toIso8601($this->started_at),
            'completed_at' => DateValue::toIso8601($this->completed_at),
            'verified_at' => DateValue::toIso8601($this->verified_at),
            'cancelled_at' => DateValue::toIso8601($this->cancelled_at),
            'cancel_reason' => $this->cancel_reason,
            'odometer_start' => $this->odometer_start !== null ? (string) $this->odometer_start : null,
            'odometer_end' => $this->odometer_end !== null ? (string) $this->odometer_end : null,
            'actual_distance' => $this->actual_distance !== null ? (string) $this->actual_distance : null,
            'freight_amount' => Money::toApiString($this->freight_amount ?? '0'),
            'legacy_freight_mode' => (bool) ($this->legacy_freight_mode ?? true),
            'contribution_amount' => $this->contribution_amount !== null
                ? Money::toApiString($this->contribution_amount)
                : null,
            'accounting_date' => DateValue::toDateString($this->accounting_date),
            'payment_method' => $this->payment_method,
            'loading_details' => $this->loading_details,
            'unloading_details' => $this->unloading_details,
            'notes' => $this->notes,
            'last_correction_reason' => $this->last_correction_reason,
            'load_places' => $this->relationLoaded('routeLoads')
                ? $this->routeLoads->map(fn ($load) => [
                    'origin_name_snapshot' => $load->origin_name_snapshot,
                    'destination_name_snapshot' => $load->destination_name_snapshot,
                ])->values()->all()
                : null,
            'loads' => $this->relationLoaded('loads')
                ? TripLoadResource::collection($this->loads)->resolve($request)
                : null,
            'stops' => $this->relationLoaded('stops')
                ? TripStopResource::collection($this->stops)->resolve($request)
                : null,
            'created_at' => DateValue::toIso8601($this->created_at),
            'updated_at' => DateValue::toIso8601($this->updated_at),
        ];

        $role = $request->attributes->get('tenant_role')
            ?? app(TenantContext::class)->role();

        return FieldVisibility::filter($payload, is_string($role) ? $role : null);
    }
}
