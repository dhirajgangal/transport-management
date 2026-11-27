<?php

namespace App\Domain\Sync\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use App\Domain\Sync\Enums\SyncOperationStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property string $operation_uuid
 * @property string $operation_type
 * @property string $payload_hash
 * @property array<string, mixed> $payload
 * @property SyncOperationStatus $status
 * @property int|null $http_status
 * @property string|null $error_code
 * @property array<string, mixed>|null $result
 * @property int|null $server_entity_id
 * @property int|null $resulting_entity_version
 * @property Carbon|null $processed_at
 */
class SyncOperation extends CompanyScopedModel
{
    protected $fillable = [
        'company_id', 'user_id', 'sync_device_id', 'operation_uuid', 'operation_type',
        'payload_hash', 'payload', 'depends_on_operation_uuid', 'client_entity_uuid',
        'entity_type', 'expected_entity_version', 'status', 'http_status', 'error_code',
        'error_message', 'result', 'server_entity_id', 'resulting_entity_version', 'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'result' => 'array',
            'status' => SyncOperationStatus::class,
            'processed_at' => 'datetime',
            'expected_entity_version' => 'integer',
            'resulting_entity_version' => 'integer',
            'http_status' => 'integer',
        ];
    }

    /** @return BelongsTo<SyncDevice, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(SyncDevice::class, 'sync_device_id');
    }
}
