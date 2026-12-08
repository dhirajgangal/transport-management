<?php

namespace App\Http\Resources\Operations;

use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Trips\Models\TripExpense;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TripExpense
 */
class TripExpenseResource extends JsonResource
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
            'trip_load_id' => $this->trip_load_id,
            'allocation_scope' => EnumValue::toString($this->allocation_scope) ?? 'trip',
            'expense_category_id' => $this->expense_category_id,
            'approval_status' => (string) ($this->approval_status ?: 'approved'),
            'rejection_reason' => $this->rejection_reason,
            'approved_at' => DateValue::toIso8601($this->approved_at),
            'amount' => Money::toApiString($this->amount),
            'expense_name' => $this->expense_name,
            'expense_description' => $this->expense_description,
            'expense_date' => DateValue::toDateString($this->expense_date),
            'notes' => $this->notes,
            'locked' => $this->isLocked(),
            'receipt_attachment_id' => $this->receipt_attachment_id,
            'created_at' => DateValue::toIso8601($this->created_at),
            'updated_at' => DateValue::toIso8601($this->updated_at),
        ];
    }
}
