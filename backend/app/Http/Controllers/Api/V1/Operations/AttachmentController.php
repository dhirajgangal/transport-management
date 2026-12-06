<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Shared\Services\AttachmentStorageService;
use App\Domain\Shared\Services\IdempotencyService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Http\Controllers\Controller;
use App\Policies\AttachmentTargetPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class AttachmentController extends Controller
{
    public function __construct(
        private readonly OperationalAccess $access,
        private readonly AttachmentStorageService $attachments,
        private readonly IdempotencyService $idempotency,
        private readonly AuditLogger $auditLogger,
        private readonly AttachmentTargetPolicy $targets,
    ) {}

    public function store(Request $request): JsonResponse
    {
        if (
            ! $this->access->canManageTrips($request->user())
            && ! $this->access->canManageDiesel($request->user())
            && ! $this->access->canManageExpenses($request->user())
        ) {
            return ApiResponse::error('forbidden', 'Not allowed to upload attachments.', 403);
        }

        $maxKb = (int) config('transport.uploads.max_kb', 5120);
        $mimes = implode(',', config('transport.uploads.allowed_mimes', ['jpg', 'jpeg', 'png', 'webp', 'pdf']));

        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.$maxKb, 'mimes:'.$mimes],
            'purpose' => ['nullable', 'string', 'max:64'],
            'attachable_type' => ['nullable', 'string', 'max:160'],
            'attachable_id' => ['nullable', 'integer'],
            'category' => ['nullable', 'string', 'max:64'],
        ]);

        $attachableType = null;
        if (! empty($data['attachable_type'])) {
            $attachableType = AttachmentTargetPolicy::TYPES[$data['attachable_type']] ?? null;
            if ($attachableType === null) {
                return ApiResponse::error('validation_error', 'Unsupported attachable_type.', 422);
            }
            // Checked before the idempotency lookup so a replay is authorized again.
            if (isset($data['attachable_id'])) {
                $this->targets->authorize($request->user(), $data['attachable_type'], (int) $data['attachable_id']);
            }
        }

        return $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $attachableType): JsonResponse {
            try {
                $attachment = $this->attachments->store(
                    $data['file'],
                    $data['category'] ?? 'operations/'.($data['purpose'] ?? 'misc'),
                    $request->user(),
                    null,
                    [
                        'purpose' => $data['purpose'] ?? null,
                        'attachable_type' => $attachableType,
                        'attachable_id' => $data['attachable_id'] ?? null,
                    ],
                );
            } catch (InvalidArgumentException $e) {
                return ApiResponse::error('validation_error', $e->getMessage(), 422);
            }

            $this->auditLogger->log('attachment.uploaded', $request->user(), $attachment->company_id, $attachment);

            return ApiResponse::success([
                'attachment' => [
                    'id' => $attachment->id,
                    'uuid' => $attachment->uuid,
                    'original_filename' => $attachment->original_filename,
                    'mime_type' => $attachment->mime_type,
                    'size_bytes' => $attachment->size_bytes,
                    'purpose' => $attachment->purpose,
                    'attachable_type' => $data['attachable_type'] ?? null,
                    'attachable_id' => $attachment->attachable_id,
                    'created_at' => DateValue::toIso8601($attachment->created_at),
                ],
            ], status: 201);
        }, null, IdempotencyService::uploadFingerprint($data));
    }
}
