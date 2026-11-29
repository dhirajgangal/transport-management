<?php

namespace App\Http\Resources;

use App\Domain\Tenancy\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Company */
class CompanyResource extends JsonResource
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
            'legal_name' => $this->legal_name,
            'code' => $this->code,
            'status' => $this->status->value,
            'timezone' => $this->timezone,
            'locale' => $this->locale,
            'currency' => $this->currency,
            'contact_name' => $this->contact_name,
            'contact_mobile' => $this->contact_mobile,
            'contact_email' => $this->contact_email,
            'city' => $this->city,
            'address' => $this->address,
            'has_logo' => $this->hasLogo(),
            'suspended_at' => $this->suspended_at?->toIso8601String(),
            'suspended_reason' => $this->suspended_reason,
        ];
    }
}
