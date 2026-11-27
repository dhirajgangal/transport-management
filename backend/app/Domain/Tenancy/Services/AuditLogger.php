<?php

namespace App\Domain\Tenancy\Services;

use App\Domain\Tenancy\Models\AuditEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

final class AuditLogger
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function log(
        string $action,
        ?User $actor = null,
        ?int $companyId = null,
        ?Model $subject = null,
        array $meta = [],
        ?Request $request = null,
    ): AuditEvent {
        $request ??= request();

        return AuditEvent::query()->create([
            'actor_user_id' => $actor?->id,
            'company_id' => $companyId ?? app(TenantContext::class)->companyId(),
            'action' => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'meta' => $meta === [] ? null : $meta,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
        ]);
    }
}
