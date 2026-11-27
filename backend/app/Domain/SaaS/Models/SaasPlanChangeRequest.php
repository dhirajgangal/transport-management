<?php

namespace App\Domain\SaaS\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Support\Str;

class SaasPlanChangeRequest extends CompanyScopedModel
{
    protected $table = 'saas_plan_change_requests';

    protected $fillable = [
        'uuid', 'company_id', 'saas_subscription_id', 'from_plan_version_id', 'to_plan_version_id',
        'change_type', 'status', 'billing_interval', 'notes', 'proration_blocked',
        'requested_by', 'resolved_by', 'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'notes' => 'array',
            'proration_blocked' => 'boolean',
            'resolved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (SaasPlanChangeRequest $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }
}
