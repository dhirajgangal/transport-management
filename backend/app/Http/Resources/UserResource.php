<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'mobile' => $this->mobile,
            'locale' => $this->locale,
            'preferred_theme' => $this->preferred_theme,
            'status' => $this->status,
            'is_platform_admin' => $this->is_platform_admin,
            'platform_role' => $this->platform_role?->value,
            'mfa_enabled' => $this->hasMfaEnabled(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
        ];
    }
}
