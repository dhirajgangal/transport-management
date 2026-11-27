<?php

namespace App\Domain\SaaS\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $event_type
 * @property Carbon $occurred_at
 */
class SaasSubscriptionEvent extends CompanyScopedModel
{
    protected $table = 'saas_subscription_events';

    protected $fillable = [
        'company_id', 'saas_subscription_id', 'event_type', 'from_status', 'to_status',
        'payload', 'actor_user_id', 'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'occurred_at' => 'datetime',
        ];
    }
}
