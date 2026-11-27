<?php

namespace App\Domain\Gps\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $event_type
 * @property Carbon $occurred_at
 */
class GpsTrackingEvent extends CompanyScopedModel
{
    protected $table = 'gps_tracking_events';

    protected $fillable = [
        'company_id', 'session_id', 'event_type', 'payload', 'actor_user_id', 'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'occurred_at' => 'datetime',
        ];
    }
}
