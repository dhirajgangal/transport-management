<?php

namespace App\Http\Controllers\Api\V1\Gps;

use App\Domain\Gps\Exceptions\GpsException;
use App\Domain\Gps\Models\GpsLocationPoint;
use App\Domain\Gps\Models\GpsTrackingConsent;
use App\Domain\Gps\Models\GpsTrackingSession;
use App\Domain\Gps\Services\GpsAccess;
use App\Domain\Gps\Services\GpsConsentService;
use App\Domain\Gps\Services\GpsLocationIngestService;
use App\Domain\Gps\Services\GpsLocationQueryService;
use App\Domain\Gps\Services\GpsRetentionService;
use App\Domain\Gps\Services\GpsSessionService;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Sync\Exceptions\SyncException;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class GpsController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly GpsConsentService $consents,
        private readonly GpsSessionService $sessions,
        private readonly GpsLocationIngestService $ingest,
        private readonly GpsLocationQueryService $query,
        private readonly GpsRetentionService $retention,
    ) {}

    public function configuration(): JsonResponse
    {
        return ApiResponse::success(['configuration' => $this->query->configuration()]);
    }

    public function grantConsent(Request $request): JsonResponse
    {
        $data = $request->validate([
            'policy_version' => ['required', 'string', 'max:64'],
            'informed' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $consent = $this->consents->grant(
                (int) $this->tenant->companyId(),
                $request->user(),
                $data,
                $this->deviceId($request),
            );
        } catch (GpsException|SaaSException|SyncException $e) {
            return $this->fail($e);
        }

        return ApiResponse::success(['consent' => $this->consentPayload($consent)], status: 201);
    }

    public function withdrawConsent(Request $request): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $consent = $this->consents->withdraw((int) $this->tenant->companyId(), $request->user(), $data);
        } catch (GpsException|SaaSException $e) {
            return $this->fail($e);
        }

        return ApiResponse::success(['consent' => $this->consentPayload($consent)]);
    }

    public function startSession(Request $request): JsonResponse
    {
        $data = $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'trip_id' => ['nullable', 'integer'],
            'work_context' => ['nullable', 'in:active_trip,authorized_work'],
            'source' => ['nullable', 'string', 'max:32'],
        ]);

        try {
            $session = $this->sessions->start(
                (int) $this->tenant->companyId(),
                $request->user(),
                $data,
                $this->requireDeviceId($request),
            );
        } catch (GpsException|SaaSException|SyncException $e) {
            return $this->fail($e);
        }

        return ApiResponse::success(['session' => $this->sessionPayload($session)], status: 201);
    }

    public function currentSession(Request $request): JsonResponse
    {
        try {
            $session = $this->sessions->current((int) $this->tenant->companyId(), $request->user());
        } catch (GpsException|SaaSException $e) {
            return $this->fail($e);
        }

        return ApiResponse::success([
            'session' => $session ? $this->sessionPayload($session) : null,
        ]);
    }

    public function pauseSession(Request $request, int $session): JsonResponse
    {
        try {
            $row = $this->sessions->pause((int) $this->tenant->companyId(), $request->user(), $session);
        } catch (GpsException|SaaSException $e) {
            return $this->fail($e);
        }

        return ApiResponse::success(['session' => $this->sessionPayload($row)]);
    }

    public function resumeSession(Request $request, int $session): JsonResponse
    {
        try {
            $row = $this->sessions->resume((int) $this->tenant->companyId(), $request->user(), $session);
        } catch (GpsException|SaaSException|SyncException $e) {
            return $this->fail($e);
        }

        return ApiResponse::success(['session' => $this->sessionPayload($row)]);
    }

    public function stopSession(Request $request, int $session): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:64'],
        ]);

        try {
            $row = $this->sessions->stop(
                (int) $this->tenant->companyId(),
                $request->user(),
                $session,
                $data['reason'] ?? null,
            );
        } catch (GpsException|SaaSException $e) {
            return $this->fail($e);
        }

        return ApiResponse::success(['session' => $this->sessionPayload($row)]);
    }

    public function ingestBatch(Request $request): JsonResponse
    {
        $data = $request->validate([
            'session_id' => ['nullable', 'integer'],
            'points' => ['required', 'array', 'min:1'],
            'points.*.client_location_uuid' => ['required', 'uuid'],
            'points.*.latitude' => ['required', 'numeric'],
            'points.*.longitude' => ['required', 'numeric'],
            'points.*.recorded_at' => ['required', 'date'],
            'points.*.horizontal_accuracy_m' => ['nullable', 'numeric'],
            'points.*.speed_mps' => ['nullable', 'numeric'],
            'points.*.heading_deg' => ['nullable', 'numeric'],
            'points.*.altitude_m' => ['nullable', 'numeric'],
        ]);

        try {
            $result = $this->ingest->ingestBatch(
                (int) $this->tenant->companyId(),
                $request->user(),
                $this->requireDeviceId($request),
                $data['points'],
                isset($data['session_id']) ? (int) $data['session_id'] : null,
            );
        } catch (GpsException|SaaSException|SyncException $e) {
            return $this->fail($e);
        }

        return ApiResponse::success($result);
    }

    public function vehicles(Request $request): JsonResponse
    {
        try {
            $rows = $this->query->listVehicles((int) $this->tenant->companyId(), $request->user());
        } catch (GpsException|SaaSException $e) {
            return $this->fail($e);
        }

        return ApiResponse::success(['vehicles' => $rows]);
    }

    public function latest(Request $request, int $vehicle): JsonResponse
    {
        try {
            $row = $this->query->latestForVehicle((int) $this->tenant->companyId(), $request->user(), $vehicle);
        } catch (GpsException|SaaSException $e) {
            return $this->fail($e);
        }

        return ApiResponse::success(['location' => $row]);
    }

    public function history(Request $request, int $vehicle): JsonResponse
    {
        return $this->historyResponse($request, ['vehicle_id' => $vehicle]);
    }

    public function tripRoute(Request $request, int $trip): JsonResponse
    {
        return $this->historyResponse($request, ['trip_id' => $trip]);
    }

    public function purge(Request $request): JsonResponse
    {
        $data = $request->validate([
            'before' => ['required', 'date'],
        ]);

        try {
            // Manage-only authorized deletion — does not invent retention policy defaults.
            if (! app(GpsAccess::class)->canManage($request->user())) {
                throw new GpsException('GPS manage permission required.', 'gps_forbidden', 403);
            }
            $result = $this->retention->authorizedDeleteBefore(
                (int) $this->tenant->companyId(),
                $request->user(),
                Carbon::parse($data['before'])->utc(),
            );
        } catch (GpsException $e) {
            return $this->fail($e);
        }

        return ApiResponse::success(['purge' => $result]);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function historyResponse(Request $request, array $filters): JsonResponse
    {
        $query = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'session_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        try {
            $result = $this->query->history(
                (int) $this->tenant->companyId(),
                $request->user(),
                array_merge($filters, $query),
            );
        } catch (GpsException|SaaSException $e) {
            return $this->fail($e);
        }

        /** @var LengthAwarePaginator $paginator */
        $paginator = $result['points'];

        return ApiResponse::success([
            'points' => collect($paginator->items())->map(fn (GpsLocationPoint $p) => [
                'id' => $p->id,
                'client_location_uuid' => $p->client_location_uuid,
                'session_id' => $p->session_id,
                'vehicle_id' => $p->vehicle_id,
                'trip_id' => $p->trip_id,
                'latitude' => (string) $p->latitude,
                'longitude' => (string) $p->longitude,
                'horizontal_accuracy_m' => $p->horizontal_accuracy_m !== null ? (string) $p->horizontal_accuracy_m : null,
                'speed_mps' => $p->speed_mps !== null ? (string) $p->speed_mps : null,
                'heading_deg' => $p->heading_deg !== null ? (string) $p->heading_deg : null,
                'altitude_m' => $p->altitude_m !== null ? (string) $p->altitude_m : null,
                'recorded_at' => $p->recorded_at?->toIso8601String(),
                'received_at' => $p->received_at?->toIso8601String(),
                'source' => $p->source,
            ])->all(),
            'observed_distance_m' => $result['observed_distance_m'],
            'distance_notes' => $result['distance_notes'],
            'distance_excluded' => $result['distance_excluded'],
        ], [
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionPayload(GpsTrackingSession $session): array
    {
        return [
            'id' => $session->id,
            'uuid' => $session->uuid,
            'status' => $session->status->value,
            'vehicle_id' => $session->vehicle_id,
            'driver_id' => $session->driver_id,
            'trip_id' => $session->trip_id,
            'sync_device_id' => $session->sync_device_id,
            'consent_id' => $session->consent_id,
            'source' => $session->source,
            'work_context' => $session->work_context,
            'started_at' => $session->started_at?->toIso8601String(),
            'paused_at' => $session->paused_at?->toIso8601String(),
            'stopped_at' => $session->stopped_at?->toIso8601String(),
            'stop_reason' => $session->stop_reason,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function consentPayload(GpsTrackingConsent $consent): array
    {
        return [
            'id' => $consent->id,
            'uuid' => $consent->uuid,
            'status' => $consent->status->value,
            'policy_version' => $consent->policy_version,
            'granted_at' => $consent->granted_at?->toIso8601String(),
            'withdrawn_at' => $consent->withdrawn_at?->toIso8601String(),
            'withdrawal_reason' => $consent->withdrawal_reason,
        ];
    }

    private function deviceId(Request $request): ?int
    {
        $header = $request->header('X-Sync-Device-Id');

        return $header !== null && $header !== '' ? (int) $header : null;
    }

    private function requireDeviceId(Request $request): int
    {
        $id = $this->deviceId($request);
        if ($id === null) {
            throw new GpsException('X-Sync-Device-Id header required.', 'gps_device_required', 422);
        }

        return $id;
    }

    private function fail(GpsException|SaaSException|SyncException $e): JsonResponse
    {
        $code = match (true) {
            $e instanceof GpsException => $e->errorCode,
            $e instanceof SaaSException => $e->errorCode,
            $e instanceof SyncException => $e->errorCode,
        };
        $status = match (true) {
            $e instanceof GpsException => $e->status,
            $e instanceof SaaSException => $e->status,
            $e instanceof SyncException => $e->status,
        };
        $details = match (true) {
            $e instanceof GpsException => $e->details,
            $e instanceof SaaSException => $e->details,
            default => [],
        };

        return ApiResponse::error($code, $e->getMessage(), $status, $details);
    }
}
