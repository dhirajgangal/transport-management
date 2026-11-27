<?php

namespace App\Http\Resources\Masters;

use App\Domain\Fuel\Models\FuelPump;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\FieldVisibility;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FuelPump
 */
class FuelPumpResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $payload = [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'name' => $this->name,
            'contact_person' => $this->contact_person,
            'mobile' => $this->mobile,
            'address' => $this->address,
            'city' => $this->city,
            'state' => $this->state,
            'pin_code' => $this->pin_code,
            'location_id' => $this->location_id,
            'current_diesel_rate' => $this->current_diesel_rate !== null
                ? Money::toApiString($this->current_diesel_rate)
                : null,
            'credit_limit' => $this->credit_limit !== null ? Money::toApiString($this->credit_limit) : null,
            'opening_payable_balance' => Money::toApiString($this->opening_payable_balance ?? '0'),
            'opening_balance_date' => DateValue::toDateString($this->opening_balance_date),
            'payment_terms_days' => $this->payment_terms_days,
            'notes' => $this->notes,
            'status' => EnumValue::toString($this->status),
            'created_at' => DateValue::toIso8601($this->created_at),
            'updated_at' => DateValue::toIso8601($this->updated_at),
        ];

        return FieldVisibility::filter($payload, app(TenantContext::class)->role());
    }
}
