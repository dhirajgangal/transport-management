<?php

namespace App\Http\Resources\Accounting;

use App\Domain\Accounting\Models\Account;
use App\Domain\Shared\Support\EnumValue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Account */
class AccountResource extends JsonResource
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
            'name' => $this->name,
            'name_hi' => $this->name_hi,
            'name_gu' => $this->name_gu,
            'classification' => EnumValue::toString($this->classification),
            'cash_kind' => $this->cash_kind,
            'normal_balance' => EnumValue::toString($this->normal_balance),
            'is_system' => (bool) $this->is_system,
            'is_postable' => (bool) $this->is_postable,
            'is_active' => (bool) $this->is_active,
            'parent_account_id' => $this->parent_account_id,
            'description' => $this->description,
        ];
    }
}
