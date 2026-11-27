<?php

namespace App\Domain\Sync\Models;

use App\Domain\Shared\Models\CompanyScopedModel;

/**
 * @property int $id
 * @property string $client_attachment_uuid
 * @property string $checksum_sha256
 * @property string $status
 * @property int|null $attachment_id
 */
class SyncAttachmentUpload extends CompanyScopedModel
{
    protected $fillable = [
        'company_id', 'user_id', 'sync_device_id', 'client_attachment_uuid', 'operation_uuid',
        'parent_entity_type', 'parent_client_entity_uuid', 'parent_server_entity_id',
        'checksum_sha256', 'mime_type', 'byte_size', 'status', 'attachment_id', 'error_code',
    ];

    protected function casts(): array
    {
        return [
            'byte_size' => 'integer',
            'parent_server_entity_id' => 'integer',
            'attachment_id' => 'integer',
        ];
    }
}
