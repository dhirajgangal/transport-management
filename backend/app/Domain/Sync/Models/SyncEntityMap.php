<?php

namespace App\Domain\Sync\Models;

use App\Domain\Shared\Models\CompanyScopedModel;

/**
 * @property int $id
 * @property string $entity_type
 * @property string $client_entity_uuid
 * @property int $server_entity_id
 * @property int $entity_version
 */
class SyncEntityMap extends CompanyScopedModel
{
    protected $fillable = [
        'company_id', 'user_id', 'entity_type', 'client_entity_uuid', 'server_entity_id', 'entity_version',
    ];

    protected function casts(): array
    {
        return [
            'entity_version' => 'integer',
            'server_entity_id' => 'integer',
        ];
    }
}
