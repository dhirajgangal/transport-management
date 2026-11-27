<?php

namespace App\Http\Resources\Accounting;

use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Shared\Support\EnumValue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PaymentAccount */
class PaymentAccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'name' => $this->name,
            'account_type' => EnumValue::toString($this->account_type),
            'gl_account_id' => $this->gl_account_id,
            'currency' => $this->currency,
            'status' => $this->status,
            'bank_name' => $this->bank_name,
            'masked_account_number' => $this->masked_account_number,
            'ifsc_masked' => $this->ifsc_masked,
            'is_default' => (bool) $this->is_default,
            'notes' => $this->notes,
        ];
    }
}
