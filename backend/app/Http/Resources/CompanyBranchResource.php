<?php

namespace App\Http\Resources;

use App\Domain\Tenancy\Models\CompanyBranch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CompanyBranch */
class CompanyBranchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'name' => $this->name,
            'code' => $this->code,
            'city' => $this->city,
            'address' => $this->address,
            'contact_mobile' => $this->contact_mobile,
            'is_head_office' => $this->is_head_office,
            'status' => $this->status,
        ];
    }
}
