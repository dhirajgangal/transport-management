<?php

namespace App\Http\Resources\Operations;

use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Shared\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DieselEntry
 */
class DieselEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'trip_id' => $this->trip_id,
            'trip_number' => $this->trip?->trip_number,
            'vehicle_id' => $this->vehicle_id,
            'driver_id' => $this->driver_id,
            'fuel_pump_id' => $this->fuel_pump_id,
            'filled_on' => DateValue::toDateString($this->filled_on),
            'filled_at' => DateValue::toIso8601($this->filled_at),
            'litres' => (string) $this->litres,
            'rate_per_litre' => Money::toApiString($this->rate_per_litre),
            'amount' => Money::toApiString($this->amount),
            'entry_basis' => $this->entry_basis ?? 'litres',
            'rate_overridden' => (bool) $this->rate_overridden,
            'rate_override_reason' => $this->rate_override_reason,
            'odometer_reading' => (string) $this->odometer_reading,
            'is_full_tank' => (bool) $this->is_full_tank,
            'payment_mode' => EnumValue::toString($this->payment_mode),
            'receipt_attachment_id' => $this->receipt_attachment_id,
            'notes' => $this->notes,
            'verified_at' => DateValue::toIso8601($this->verified_at),
            'posted' => $this->payable !== null,
            'created_at' => DateValue::toIso8601($this->created_at),
            'updated_at' => DateValue::toIso8601($this->updated_at),
        ];
    }
}
