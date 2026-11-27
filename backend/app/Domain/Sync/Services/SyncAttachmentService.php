<?php

namespace App\Domain\Sync\Services;

use App\Domain\Shared\Services\AttachmentStorageService;
use App\Domain\Sync\Exceptions\SyncException;
use App\Domain\Sync\Models\SyncAttachmentUpload;
use App\Domain\Sync\Models\SyncDevice;
use App\Domain\Sync\Models\SyncEntityMap;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class SyncAttachmentService
{
    public function __construct(
        private readonly AttachmentStorageService $attachments,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    public function upload(
        int $companyId,
        User $actor,
        SyncDevice $device,
        UploadedFile $file,
        array $meta,
    ): array {
        $clientUuid = (string) $meta['client_attachment_uuid'];
        $checksum = hash_file('sha256', $file->getRealPath()) ?: '';
        if ($checksum === '') {
            throw new SyncException('Unable to checksum attachment.', 'sync_attachment_checksum_failed', 422);
        }
        if (! empty($meta['checksum_sha256']) && ! hash_equals((string) $meta['checksum_sha256'], $checksum)) {
            throw new SyncException('Attachment checksum mismatch.', 'sync_attachment_checksum_mismatch', 422);
        }

        return DB::transaction(function () use ($companyId, $actor, $device, $file, $meta, $clientUuid, $checksum) {
            $existing = SyncAttachmentUpload::query()
                ->where('company_id', $companyId)
                ->where('client_attachment_uuid', $clientUuid)
                ->lockForUpdate()
                ->first();

            if ($existing !== null && $existing->status === 'stored' && $existing->attachment_id) {
                return [
                    'client_attachment_uuid' => $clientUuid,
                    'status' => 'stored',
                    'attachment_id' => $existing->attachment_id,
                    'replayed' => true,
                ];
            }

            $byChecksum = SyncAttachmentUpload::query()
                ->where('company_id', $companyId)
                ->where('user_id', $actor->id)
                ->where('checksum_sha256', $checksum)
                ->where('status', 'stored')
                ->whereNotNull('attachment_id')
                ->first();
            if ($byChecksum !== null && ($existing === null || $existing->id === $byChecksum->id)) {
                $row = SyncAttachmentUpload::query()->updateOrCreate(
                    [
                        'company_id' => $companyId,
                        'client_attachment_uuid' => $clientUuid,
                    ],
                    [
                        'user_id' => $actor->id,
                        'sync_device_id' => $device->id,
                        'operation_uuid' => $meta['operation_uuid'] ?? null,
                        'checksum_sha256' => $checksum,
                        'mime_type' => $file->getMimeType(),
                        'byte_size' => $file->getSize() ?: 0,
                        'status' => 'stored',
                        'attachment_id' => $byChecksum->attachment_id,
                    ],
                );

                return [
                    'client_attachment_uuid' => $clientUuid,
                    'status' => 'stored',
                    'attachment_id' => $row->attachment_id,
                    'replayed' => true,
                    'deduped_by_checksum' => true,
                ];
            }

            $parentServerId = $meta['parent_server_entity_id'] ?? null;
            if (! empty($meta['parent_client_entity_uuid']) && ! empty($meta['parent_entity_type'])) {
                $parentServerId = SyncEntityMap::query()
                    ->where('company_id', $companyId)
                    ->where('entity_type', $meta['parent_entity_type'])
                    ->where('client_entity_uuid', $meta['parent_client_entity_uuid'])
                    ->value('server_entity_id');
            }

            $attachment = $this->attachments->store($file, 'sync-receipts', $actor, $companyId, [
                'purpose' => $meta['purpose'] ?? 'sync_receipt',
                'attachable_type' => $meta['parent_entity_type'] ?? null,
                'attachable_id' => $parentServerId,
            ]);

            $row = SyncAttachmentUpload::query()->updateOrCreate(
                [
                    'company_id' => $companyId,
                    'client_attachment_uuid' => $clientUuid,
                ],
                [
                    'user_id' => $actor->id,
                    'sync_device_id' => $device->id,
                    'operation_uuid' => $meta['operation_uuid'] ?? null,
                    'parent_entity_type' => $meta['parent_entity_type'] ?? null,
                    'parent_client_entity_uuid' => $meta['parent_client_entity_uuid'] ?? null,
                    'parent_server_entity_id' => $parentServerId,
                    'checksum_sha256' => $checksum,
                    'mime_type' => $attachment->mime_type,
                    'byte_size' => $attachment->size_bytes,
                    'status' => 'stored',
                    'attachment_id' => $attachment->id,
                ],
            );

            $this->auditLogger->log('sync.attachment.stored', $actor, $companyId, $row);

            return [
                'client_attachment_uuid' => $clientUuid,
                'status' => 'stored',
                'attachment_id' => $attachment->id,
                'attachment_uuid' => $attachment->uuid,
                'replayed' => false,
            ];
        });
    }
}
