<?php

namespace App\Http\Resources;

use App\Domain\Tenancy\Models\CompanyMembership;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CompanyMembership */
class MembershipResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'role' => $this->role->value,
            'status' => $this->status->value,
            'permissions' => $this->permissions(),
            'company' => new CompanyResource($this->whenLoaded('company')),
            'accepted_at' => $this->accepted_at?->toIso8601String(),
        ];
    }
}
