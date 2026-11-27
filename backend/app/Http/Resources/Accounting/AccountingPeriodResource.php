<?php

namespace App\Http\Resources\Accounting;

use App\Domain\Accounting\Models\AccountingPeriod;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AccountingPeriod */
class AccountingPeriodResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'code' => $this->code,
            'year' => $this->year,
            'month' => $this->month,
            'starts_on' => DateValue::toDateString($this->starts_on),
            'ends_on' => DateValue::toDateString($this->ends_on),
            'status' => EnumValue::toString($this->status),
            'locked_at' => DateValue::toIso8601($this->locked_at),
        ];
    }
}
