<?php

namespace App\Domain\Sync\Services;

use App\Domain\Shared\Models\Attachment;
use App\Domain\Shared\Services\AttachmentStorageService;
use App\Domain\Sync\Exceptions\SyncException;
use App\Domain\Sync\Models\SyncAttachmentUpload;
use App\Domain\Sync\Models\SyncDevice;
use App\Domain\Sync\Models\SyncEntityMap;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use App\Policies\AttachmentTargetPolicy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class SyncAttachmentService
{
    public function __construct(
        private readonly AttachmentStorageService $attachments,
        private readonly AuditLogger $auditLogger,
        private readonly AttachmentTargetPolicy $targets,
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

            // The stored type and id are read back as proof of ownership (delivery evidence), so neither is trusted.
            $parentType = $meta['parent_entity_type'] ?? null;
            if ($parentType !== null) {
                if (! isset(AttachmentTargetPolicy::TYPES[$parentType])) {
                    throw new SyncException('Unsupported parent_entity_type.', 'sync_attachment_parent_unsupported', 422);
                }
                if ($parentServerId !== null) {
                    $this->targets->authorize($actor, $parentType, (int) $parentServerId);
                }
            }

            $attachment = $this->attachments->store($file, 'sync-receipts', $actor, $companyId, [
                'purpose' => $meta['purpose'] ?? 'sync_receipt',
                'attachable_type' => $parentType,
                'attachable_id' => $parentType === null ? null : $parentServerId,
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

    /**
     * Removes a receipt this user uploaded for an entry they then discarded. A file that any record
     * uses is kept. Repeating the call is harmless.
     */
    public function discard(int $companyId, User $actor, string $clientUuid): bool
    {
        return DB::transaction(function () use ($companyId, $actor, $clientUuid) {
            $row = SyncAttachmentUpload::query()
                ->where('company_id', $companyId)
                ->where('user_id', $actor->id)
                ->where('client_attachment_uuid', $clientUuid)
                ->lockForUpdate()
                ->first();
            if ($row === null || ! $row->attachment_id) {
                return false;
            }
            $id = (int) $row->attachment_id;
            $inUse = SyncAttachmentUpload::query()->where('attachment_id', $id)->whereKeyNot($row->id)->exists()
                || $this->isReferenced($id);
            if ($inUse) {
                return false;
            }
            $attachment = Attachment::query()->where('company_id', $companyId)->whereKey($id)->first();
            $row->delete();
            if ($attachment !== null) {
                $this->auditLogger->log('sync.attachment.discarded', $actor, $companyId, $attachment);
                $this->attachments->delete($attachment);
            }

            return true;
        });
    }

    /** Looks at every column that can point at an attachment, so a new record type is covered too. */
    private function isReferenced(int $attachmentId): bool
    {
        $columns = DB::select("SELECT table_name AS t, column_name AS c FROM information_schema.columns
            WHERE table_schema = DATABASE() AND column_name LIKE '%attachment_id' AND table_name != 'sync_attachment_uploads'
            AND column_name != 'client_attachment_id'");
        foreach ($columns as $column) {
            if (DB::table($column->t)->where($column->c, $attachmentId)->exists()) {
                return true;
            }
        }

        return false;
    }
}
