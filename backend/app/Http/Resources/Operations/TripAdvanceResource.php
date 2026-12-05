<?php

namespace App\Http\Resources\Operations;

use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\FieldVisibility;
use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Models\TripAdvance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TripAdvance
 */
class TripAdvanceResource extends JsonResource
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
            'driver_id' => $this->driver_id,
            'advance_kind' => EnumValue::toString($this->advance_kind),
            'amount' => Money::toApiString($this->amount),
            'posting_status' => (string) ($this->posting_status ?: 'unposted'),
            'payment_mode' => EnumValue::toString($this->payment_mode),
            'advance_date' => DateValue::toDateString($this->advance_date),
            'notes' => $this->notes,
            'advance_amount' => Money::toApiString($this->amount),
            'created_at' => DateValue::toIso8601($this->created_at),
        ];

        $role = $request->attributes->get('tenant_role')
            ?? app(TenantContext::class)->role();

        return FieldVisibility::filter($payload, is_string($role) ? $role : null);
    }
}
