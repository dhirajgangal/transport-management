<?php

namespace App\Http\Resources\Masters;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Tenancy\Services\FieldVisibility;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Vehicle
 */
class VehicleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $currentDriver = $this->relationLoaded('currentAssignment')
            ? $this->currentAssignment?->driver
            : null;

        $payload = [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'registration_number' => $this->registration_number,
            'vehicle_type_id' => $this->vehicle_type_id,
            'vehicle_type' => $this->whenLoaded('vehicleType', fn () => [
                'id' => $this->vehicleType?->id,
                'name' => $this->vehicleType?->name,
            ]),
            'branch_id' => $this->branch_id,
            'brand' => $this->brand,
            'model' => $this->model,
            'manufacturing_year' => $this->manufacturing_year,
            'ownership_type' => EnumValue::toString($this->ownership_type),
            'loading_capacity' => $this->loading_capacity !== null ? (string) $this->loading_capacity : null,
            'capacity_unit' => $this->capacity_unit,
            'fuel_type' => $this->fuel_type,
            'opening_odometer' => (string) $this->opening_odometer,
            'current_odometer' => (string) $this->current_odometer,
            'rented_owner_name' => $this->rented_owner_name,
            'rented_owner_mobile' => $this->rented_owner_mobile,
            'rented_owner_address' => $this->rented_owner_address,
            'image_attachment_id' => $this->image_attachment_id,
            'insurance_policy_number' => $this->insurance_policy_number,
            'insurance_provider' => $this->insurance_provider,
            'insurance_expires_on' => DateValue::toDateString($this->insurance_expires_on),
            'fitness_certificate_number' => $this->fitness_certificate_number,
            'fitness_expires_on' => DateValue::toDateString($this->fitness_expires_on),
            'permit_number' => $this->permit_number,
            'permit_expires_on' => DateValue::toDateString($this->permit_expires_on),
            'puc_number' => $this->puc_number,
            'puc_expires_on' => DateValue::toDateString($this->puc_expires_on),
            'notes' => $this->notes,
            'status' => EnumValue::toString($this->status),
            'assigned_driver' => $currentDriver ? [
                'id' => $currentDriver->id,
                'name' => $currentDriver->name,
                'mobile' => $currentDriver->mobile,
            ] : null,
            'documents_summary' => $this->whenLoaded('documents', function () {
                return $this->documents
                    ->where('is_current', true)
                    ->map(fn ($doc) => [
                        'id' => $doc->id,
                        'document_type' => EnumValue::toString($doc->document_type),
                        'expires_on' => DateValue::toDateString($doc->expires_on),
                    ])->values()->all();
            }),
            'created_at' => DateValue::toIso8601($this->created_at),
            'updated_at' => DateValue::toIso8601($this->updated_at),
        ];

        $role = $request->attributes->get('tenant_role')
            ?? app(TenantContext::class)->role();

        return FieldVisibility::filter($payload, is_string($role) ? $role : null);
    }
}
