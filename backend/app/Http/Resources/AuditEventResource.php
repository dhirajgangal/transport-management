<?php

namespace App\Http\Resources;

use App\Domain\Shared\Support\SensitiveValueRedactor;
use App\Domain\Tenancy\Models\AuditEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AuditEvent */
class AuditEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'actor_user_id' => $this->actor_user_id,
            'company_id' => $this->company_id,
            'action' => $this->action,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'meta' => SensitiveValueRedactor::redact($this->meta),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
