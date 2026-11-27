<?php

namespace App\Http\Resources\Operations;

use App\Domain\Fleet\Models\VehicleExpense;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin VehicleExpense
 */
class VehicleExpenseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'vehicle_id' => $this->vehicle_id,
            'expense_category_id' => $this->expense_category_id,
            'amount' => Money::toApiString($this->amount),
            'expense_date' => DateValue::toDateString($this->expense_date),
            'notes' => $this->notes,
            'receipt_attachment_id' => $this->receipt_attachment_id,
            'created_at' => DateValue::toIso8601($this->created_at),
            'updated_at' => DateValue::toIso8601($this->updated_at),
        ];
    }
}
