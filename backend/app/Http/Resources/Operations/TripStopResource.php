<?php

namespace App\Http\Resources\Operations;

use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Trips\Models\TripStop;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TripStop
 */
class TripStopResource extends JsonResource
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
            'trip_load_id' => $this->trip_load_id,
            'sequence' => $this->sequence,
            'stop_type' => EnumValue::toString($this->stop_type),
            'location_id' => $this->location_id,
            'location_name_snapshot' => $this->location_name_snapshot,
            'address' => $this->address,
            'planned_at' => DateValue::toIso8601($this->planned_at),
            'arrived_at' => DateValue::toIso8601($this->arrived_at),
            'departed_at' => DateValue::toIso8601($this->departed_at),
            'notes' => $this->notes,
        ];
    }
}
