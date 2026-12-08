<?php

namespace App\Http\Resources\Masters;

use App\Domain\Fleet\Models\Driver;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Services\FieldVisibility;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Driver
 */
class DriverResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $vehicle = $this->relationLoaded('currentAssignment')
            ? $this->currentAssignment?->vehicle
            : null;

        // Older profiles carry the user but not the membership.
        $membership = $this->membership ?? ($this->user_id === null ? null : CompanyMembership::query()
            ->where('company_id', $this->company_id)->where('user_id', $this->user_id)->where('role', 'driver')->first());
        $login = $membership?->loginState() ?? 'none';

        $payload = [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'name' => $this->name,
            'mobile' => $this->mobile,
            'address' => $this->address,
            'licence_number' => $this->licence_number,
            'licence_type' => $this->licence_type,
            'licence_issued_on' => DateValue::toDateString($this->licence_issued_on),
            'licence_expires_on' => DateValue::toDateString($this->licence_expires_on),
            'joined_on' => DateValue::toDateString($this->joined_on),
            'salary_type' => EnumValue::toString($this->salary_type),
            'salary_amount' => $this->salary_amount !== null ? Money::toApiString($this->salary_amount) : null,
            'compensation_type' => EnumValue::toString($this->compensation_type),
            'emergency_contact_name' => $this->emergency_contact_name,
            'emergency_contact_mobile' => $this->emergency_contact_mobile,
            'photo_attachment_id' => $this->photo_attachment_id,
            'user_id' => $this->user_id,
            'membership_id' => $this->membership_id,
            'has_pin' => $login === 'pin',
            'login_state' => $login,
            // The number the driver signs in with (normally the profile's own number).
            'login_mobile' => $this->user_id !== null && $this->relationLoaded('user') ? $this->user?->mobile : null,
            'employment_status' => EnumValue::toString($this->employment_status),
            'notes' => $this->notes,
            'assigned_vehicle' => $vehicle ? [
                'id' => $vehicle->id,
                'registration_number' => $vehicle->registration_number,
            ] : null,
            'created_at' => DateValue::toIso8601($this->created_at),
            'updated_at' => DateValue::toIso8601($this->updated_at),
        ];

        return FieldVisibility::filter($payload, app(TenantContext::class)->role());
    }
}
