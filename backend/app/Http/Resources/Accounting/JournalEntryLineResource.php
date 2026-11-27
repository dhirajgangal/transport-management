<?php

namespace App\Http\Resources\Accounting;

use App\Domain\Accounting\Models\JournalEntryLine;
use App\Domain\Shared\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin JournalEntryLine */
class JournalEntryLineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'line_no' => $this->line_no,
            'account_id' => $this->account_id,
            'debit' => Money::toApiString($this->debit),
            'credit' => Money::toApiString($this->credit),
            'description' => $this->description,
            'vehicle_id' => $this->vehicle_id,
            'vehicle_group_id' => $this->vehicle_group_id,
            'party_id' => $this->party_id,
            'fuel_pump_id' => $this->fuel_pump_id,
            'driver_id' => $this->driver_id,
            'partner_id' => $this->partner_id,
            'trip_id' => $this->trip_id,
            'trip_load_id' => $this->trip_load_id,
            'payment_account_id' => $this->payment_account_id,
        ];
    }
}
