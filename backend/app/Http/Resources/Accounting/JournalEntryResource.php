<?php

namespace App\Http\Resources\Accounting;

use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Shared\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin JournalEntry */
class JournalEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'journal_number' => $this->journal_number,
            'accounting_date' => DateValue::toDateString($this->accounting_date),
            'posted_at' => DateValue::toIso8601($this->posted_at),
            'accounting_period_id' => $this->accounting_period_id,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'purpose' => $this->purpose,
            'description' => $this->description,
            'status' => EnumValue::toString($this->status),
            'reverses_journal_entry_id' => $this->reverses_journal_entry_id,
            'reversed_by_journal_entry_id' => $this->reversed_by_journal_entry_id,
            'reversal_reason' => $this->reversal_reason,
            'currency' => $this->currency,
            'total_debit' => Money::toApiString($this->total_debit),
            'total_credit' => Money::toApiString($this->total_credit),
            'lines' => JournalEntryLineResource::collection($this->whenLoaded('lines')),
        ];
    }
}
