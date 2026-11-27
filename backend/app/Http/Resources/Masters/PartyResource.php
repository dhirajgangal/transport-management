<?php

namespace App\Http\Resources\Masters;

use App\Domain\Parties\Models\Party;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\FieldVisibility;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Party
 */
class PartyResource extends JsonResource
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
            'email' => $this->email,
            'billing_address' => $this->billing_address,
            'city' => $this->city,
            'state' => $this->state,
            'pin_code' => $this->pin_code,
            'gstin' => $this->gstin,
            'credit_limit' => $this->credit_limit !== null ? Money::toApiString($this->credit_limit) : null,
            'payment_terms_days' => $this->payment_terms_days,
            'opening_balance' => Money::toApiString($this->opening_balance ?? '0'),
            'opening_balance_type' => EnumValue::toString($this->opening_balance_type),
            'opening_balance_date' => DateValue::toDateString($this->opening_balance_date),
            'notes' => $this->notes,
            'status' => EnumValue::toString($this->status),
            'created_at' => DateValue::toIso8601($this->created_at),
            'updated_at' => DateValue::toIso8601($this->updated_at),
        ];

        return FieldVisibility::filter($payload, app(TenantContext::class)->role());
    }
}
