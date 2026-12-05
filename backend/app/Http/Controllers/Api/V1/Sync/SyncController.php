<?php

namespace App\Http\Controllers\Api\V1\Sync;

use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Sync\Exceptions\SyncException;
use App\Domain\Sync\Models\SyncDevice;
use App\Domain\Sync\Models\SyncOperation;
use App\Domain\Sync\Services\SyncAttachmentService;
use App\Domain\Sync\Services\SyncBootstrapService;
use App\Domain\Sync\Services\SyncConflictService;
use App\Domain\Sync\Services\SyncDeviceService;
use App\Domain\Sync\Services\SyncPullService;
use App\Domain\Sync\Services\SyncPushService;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class SyncController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly SyncDeviceService $devices,
        private readonly SyncBootstrapService $bootstrap,
        private readonly SyncPullService $pull,
        private readonly SyncPushService $push,
        private readonly SyncConflictService $conflicts,
        private readonly SyncAttachmentService $attachments,
    ) {}

    public function registerDevice(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_uuid' => ['required', 'uuid'],
            'device_name' => ['nullable', 'string', 'max:120'],
            'platform' => ['nullable', 'string', 'max:32'],
            'app_version' => ['nullable', 'string', 'max:32'],
        ]);

        try {
            $device = $this->devices->register(
                (int) $this->tenant->companyId(),
                $request->user(),
                $data,
                $request->user()->currentAccessToken(),
            );
        } catch (SyncException $e) {
            return $this->syncError($e);
        }

        return ApiResponse::success([
            'device' => [
                'id' => $device->id,
                'uuid' => $device->uuid,
                'device_uuid' => $device->device_uuid,
                'status' => $device->status,
                'protocol_version' => $device->protocol_version,
            ],
        ], status: 201);
    }

    public function revokeDevice(Request $request, int $device): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $row = $this->devices->revoke(
                (int) $this->tenant->companyId(),
                $device,
                $request->user(),
                $data['reason'] ?? null,
            );
        } catch (SyncException $e) {
            return $this->syncError($e);
        }

        return ApiResponse::success([
            'device' => [
                'id' => $row->id,
                'status' => $row->status,
                'revoked_at' => $row->revoked_at?->toIso8601String(),
            ],
        ]);
    }

    public function bootstrap(Request $request): JsonResponse
    {
        try {
            $device = $this->resolveDevice($request);
            $payload = $this->bootstrap->bootstrap(
                (int) $this->tenant->companyId(),
                $request->user(),
                $device,
            );
        } catch (SyncException $e) {
            return $this->syncError($e);
        }

        return ApiResponse::success($payload);
    }

    public function pull(Request $request): JsonResponse
    {
        $data = $request->validate([
            'cursor' => ['nullable', 'integer', 'min:0'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        try {
            $device = $this->resolveDevice($request);
            $payload = $this->pull->pull(
                (int) $this->tenant->companyId(),
                $request->user(),
                $device,
                isset($data['cursor']) ? (int) $data['cursor'] : null,
                isset($data['limit']) ? (int) $data['limit'] : null,
            );
        } catch (SyncException $e) {
            return $this->syncError($e);
        }

        return ApiResponse::success($payload);
    }

    public function push(Request $request): JsonResponse
    {
        $data = $request->validate([
            'operations' => ['required', 'array', 'max:50'],
            'operations.*.operation_uuid' => ['required', 'uuid'],
            'operations.*.operation_type' => ['required', 'string', 'max:64'],
            'operations.*.payload' => ['required', 'array'],
            'operations.*.depends_on_operation_uuid' => ['nullable', 'uuid'],
            'operations.*.client_entity_uuid' => ['nullable', 'uuid'],
            'operations.*.entity_type' => ['nullable', 'string', 'max:64'],
            'operations.*.expected_entity_version' => ['nullable', 'integer', 'min:1'],
        ]);

        try {
            $device = $this->resolveDevice($request);
            $result = $this->push->push(
                (int) $this->tenant->companyId(),
                $request->user(),
                $device,
                $data['operations'],
            );
        } catch (SyncException $e) {
            return $this->syncError($e);
        }

        return ApiResponse::success([
            'protocol_version' => SyncDeviceService::PROTOCOL_VERSION,
            'server_time' => now()->toIso8601String(),
            'results' => $result['results'],
            'summary' => $result['summary'],
            'transaction_boundary' => 'per_operation',
        ]);
    }

    public function showOperation(Request $request, string $uuid): JsonResponse
    {
        $op = SyncOperation::query()
            ->where('company_id', (int) $this->tenant->companyId())
            ->where('user_id', $request->user()->id)
            ->where('operation_uuid', $uuid)
            ->first();

        if ($op === null) {
            return ApiResponse::error('sync_operation_not_found', 'Operation not found.', 404);
        }

        return ApiResponse::success([
            'operation' => [
                'operation_uuid' => $op->operation_uuid,
                'operation_type' => $op->operation_type,
                'status' => $op->status->value,
                'error_code' => $op->error_code,
                'http_status' => $op->http_status,
                'result' => $op->result,
                'server_entity_id' => $op->server_entity_id,
                'entity_version' => $op->resulting_entity_version,
                'processed_at' => $op->processed_at?->toIso8601String(),
            ],
        ]);
    }

    public function conflicts(Request $request): JsonResponse
    {
        $rows = $this->conflicts->listOpen((int) $this->tenant->companyId(), $request->user());

        return ApiResponse::success(['conflicts' => $rows]);
    }

    public function resolveConflict(Request $request, int $conflict): JsonResponse
    {
        $data = $request->validate([
            'resolution_action' => ['required', 'string', 'max:64'],
        ]);

        try {
            $row = $this->conflicts->resolve(
                (int) $this->tenant->companyId(),
                $conflict,
                $request->user(),
                $data,
            );
        } catch (SyncException $e) {
            return $this->syncError($e);
        }

        return ApiResponse::success(['conflict' => $row]);
    }

    public function discardAttachment(Request $request, string $clientUuid): JsonResponse
    {
        $removed = $this->attachments->discard((int) $this->tenant->companyId(), $request->user(), $clientUuid);

        return ApiResponse::success(['removed' => $removed]);
    }

    public function uploadAttachment(Request $request): JsonResponse
    {
        $maxKb = (int) config('transport.uploads.max_kb', 5120);
        $mimes = implode(',', config('transport.uploads.allowed_mimes', ['jpg', 'jpeg', 'png', 'webp', 'pdf']));

        $meta = $request->validate([
            'file' => ['required', 'file', 'max:'.$maxKb, 'mimes:'.$mimes],
            'client_attachment_uuid' => ['required', 'uuid'],
            'checksum_sha256' => ['nullable', 'string', 'size:64'],
            'operation_uuid' => ['nullable', 'uuid'],
            'parent_entity_type' => ['nullable', 'string', 'max:64'],
            'parent_client_entity_uuid' => ['nullable', 'uuid'],
            'parent_server_entity_id' => ['nullable', 'integer'],
            'purpose' => ['nullable', 'string', 'max:64'],
        ]);

        try {
            $device = $this->resolveDevice($request);
            $result = $this->attachments->upload(
                (int) $this->tenant->companyId(),
                $request->user(),
                $device,
                $meta['file'],
                $meta,
            );
        } catch (SyncException $e) {
            return $this->syncError($e);
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error('validation_error', $e->getMessage(), 422);
        }

        return ApiResponse::success(['attachment' => $result], status: 201);
    }

    private function resolveDevice(Request $request): SyncDevice
    {
        $companyId = (int) $this->tenant->companyId();
        $deviceId = $request->header('X-Sync-Device-Id') ?? $request->input('sync_device_id');

        if ($deviceId !== null && $deviceId !== '') {
            $device = $this->devices->requireActive($companyId, (int) $deviceId);
            if ((int) $device->user_id !== (int) $request->user()->id) {
                throw new SyncException('Device does not belong to authenticated user.', 'sync_device_forbidden', 403);
            }

            return $device;
        }

        $device = $this->devices->touchFromToken($companyId, $request->user(), $request->user()->currentAccessToken());
        if ($device === null) {
            throw new SyncException(
                'Register a sync device before bootstrap/pull/push.',
                'sync_device_required',
                422,
            );
        }

        return $this->devices->requireActive($companyId, (int) $device->id);
    }

    private function syncError(SyncException $e): JsonResponse
    {
        return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
    }
}
