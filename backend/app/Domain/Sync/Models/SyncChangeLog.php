<?php

namespace App\Domain\Sync\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property string $entity_type
 * @property int $entity_id
 * @property string|null $entity_uuid
 * @property int $entity_version
 * @property string $change_type
 * @property array<string, mixed>|null $payload
 * @property int|null $visible_to_user_id
 * @property bool $driver_visible
 * @property int|null $actor_user_id
 * @property Carbon $occurred_at
 */
class SyncChangeLog extends CompanyScopedModel
{
    protected $table = 'sync_change_log';

    protected $fillable = [
        'company_id', 'entity_type', 'entity_id', 'entity_uuid', 'entity_version',
        'change_type', 'payload', 'visible_to_user_id', 'driver_visible', 'actor_user_id', 'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'driver_visible' => 'boolean',
            'occurred_at' => 'datetime',
            'entity_version' => 'integer',
        ];
    }
}
