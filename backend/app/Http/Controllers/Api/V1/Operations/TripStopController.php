<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Fleet\Models\Location;
use App\Domain\Shared\Models\Attachment;
use App\Domain\Shared\Services\AttachmentStorageService;
use App\Domain\Shared\Services\IdempotencyService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Enums\TripStatus;
use App\Domain\Trips\Enums\TripStopType;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripStop;
use App\Http\Controllers\Controller;
use App\Http\Resources\Operations\TripStopResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TripStopController extends Controller
{
    public function __construct(
        private readonly IdempotencyService $idempotency,
        private readonly TenantContext $tenantContext,
        private readonly OperationalAccess $access,
        private readonly AuditLogger $auditLogger,
        private readonly AttachmentStorageService $attachments,
    ) {}

    public function index(Request $request, int $trip): JsonResponse
    {
        if (! $this->access->canReadTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Trip::query()->findOrFail($trip);
        if ($this->access->isDriver($request->user()) && $model->driver_id !== $this->access->driverProfileId($request->user())) {
            return ApiResponse::error('forbidden', 'Trip not assigned to you.', 403);
        }
        $rows = TripStop::query()->where('trip_id', $model->id)->orderBy('sequence')->get();

        $evidence = Attachment::query()
            ->where('attachable_type', TripStop::class)
            ->whereIn('attachable_id', $rows->pluck('id'))
            ->orderBy('id')
            ->get()
            ->groupBy('attachable_id');
        $stops = [];
        foreach ($rows as $row) {
            $stops[] = (new TripStopResource($row))->resolve() + [
                'evidence' => $evidence->get($row->id, collect())->map(fn (Attachment $a): array => [
                    'id' => $a->id,
                    'extension' => $a->extension,
                    'uploaded_at' => DateValue::toIso8601($a->created_at),
                ])->values()->all(),
            ];
        }

        return ApiResponse::success([
            'stops' => $stops,
            'can_record_progress' => $this->progressRefusal($request, $model) === null,
        ]);
    }

    public function store(Request $request, int $trip): JsonResponse
    {
        if (! $this->access->canManageTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $tripModel = Trip::query()->findOrFail($trip);
        $data = $this->validated($request);

        try {
            $this->assertMutable($tripModel);
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error('validation_error', $e->getMessage(), 422);
        }

        return $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $tripModel): JsonResponse {
            $stop = DB::transaction(function () use ($tripModel, $data, $request) {
                $sequence = (int) ($data['sequence'] ?? ((int) TripStop::query()
                    ->where('trip_id', $tripModel->id)
                    ->max('sequence')) + 1);

                $location = isset($data['location_id'])
                    ? Location::query()->findOrFail((int) $data['location_id'])
                    : null;

                return TripStop::query()->create([
                    'company_id' => $this->tenantContext->companyId(),
                    'trip_id' => $tripModel->id,
                    'trip_load_id' => $data['trip_load_id'] ?? null,
                    'sequence' => $sequence,
                    'stop_type' => $data['stop_type'],
                    'location_id' => $location?->id,
                    'location_name_snapshot' => $location !== null
                        ? $location->name
                        : ($data['location_name_snapshot'] ?? null),
                    'address' => $data['address'] ?? null,
                    'planned_at' => $data['planned_at'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'created_by' => $request->user()->id,
                    'updated_by' => $request->user()->id,
                ]);
            });

            $this->auditLogger->log('trip_stop.created', $request->user(), $stop->company_id, $stop);

            return ApiResponse::success([
                'stop' => (new TripStopResource($stop))->resolve(),
            ], status: 201);
        });
    }

    public function update(Request $request, int $trip, int $stop): JsonResponse
    {
        if (! $this->access->canManageTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $tripModel = Trip::query()->findOrFail($trip);
        try {
            $this->assertMutable($tripModel);
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error('validation_error', $e->getMessage(), 422);
        }
        $model = TripStop::query()->where('trip_id', $trip)->whereKey($stop)->firstOrFail();
        $data = $this->validated($request, partial: true);

        if (array_key_exists('location_id', $data)) {
            $location = $data['location_id'] !== null
                ? Location::query()->findOrFail((int) $data['location_id'])
                : null;
            $model->location_id = $location?->id;
            $model->location_name_snapshot = $location !== null
                ? $location->name
                : ($data['location_name_snapshot'] ?? null);
        }

        foreach (['trip_load_id', 'sequence', 'stop_type', 'address', 'planned_at', 'arrived_at', 'departed_at', 'notes', 'location_name_snapshot'] as $field) {
            if (array_key_exists($field, $data) && $field !== 'location_name_snapshot') {
                $model->{$field} = $data[$field];
            }
        }

        $model->updated_by = $request->user()->id;
        $model->save();

        $this->auditLogger->log('trip_stop.updated', $request->user(), $model->company_id, $model);

        return ApiResponse::success([
            'stop' => (new TripStopResource($model->fresh()))->resolve(),
        ]);
    }

    public function destroy(Request $request, int $trip, int $stop): JsonResponse
    {
        if (! $this->access->canManageTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $tripModel = Trip::query()->findOrFail($trip);
        try {
            $this->assertMutable($tripModel);
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error('validation_error', $e->getMessage(), 422);
        }
        $model = TripStop::query()->where('trip_id', $trip)->whereKey($stop)->firstOrFail();
        $model->delete();
        $this->auditLogger->log('trip_stop.deleted', $request->user(), $model->company_id, $model);

        return ApiResponse::success(['deleted' => true]);
    }

    /**
     * Arrival and completion only. The server stamps the time, and a recorded time is never replaced
     * here; the office corrects it through update().
     */
    public function progress(Request $request, int $trip, int $stop): JsonResponse
    {
        $tripModel = Trip::query()->findOrFail($trip);
        if ($refusal = $this->progressRefusal($request, $tripModel)) {
            return $refusal;
        }
        TripStop::query()->where('trip_id', $trip)->whereKey($stop)->firstOrFail();
        $action = $request->validate(['action' => ['required', Rule::in(['arrive', 'complete'])]])['action'];

        return $this->idempotency->handle($request, $request->user(), fn (): JsonResponse => DB::transaction(function () use ($request, $trip, $stop, $action): JsonResponse {
            $model = TripStop::query()->where('trip_id', $trip)->whereKey($stop)->lockForUpdate()->firstOrFail();
            if ($action === 'complete' && $model->arrived_at === null) {
                return ApiResponse::error('stop_not_arrived', 'Record the arrival first.', 422);
            }
            $field = $action === 'arrive' ? 'arrived_at' : 'departed_at';
            if ($model->{$field} === null) {
                $model->{$field} = now();
                $model->updated_by = $request->user()->id;
                $model->save();
                $this->auditLogger->log('trip_stop.'.($action === 'arrive' ? 'arrived' : 'completed'), $request->user(), $model->company_id, $model);
            }

            return ApiResponse::success(['stop' => (new TripStopResource($model))->resolve()]);
        }));
    }

    public function storeEvidence(Request $request, int $trip, int $stop): JsonResponse
    {
        $tripModel = Trip::query()->findOrFail($trip);
        if ($refusal = $this->progressRefusal($request, $tripModel)) {
            return $refusal;
        }
        $model = TripStop::query()->where('trip_id', $trip)->whereKey($stop)->firstOrFail();
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.(int) config('transport.uploads.max_kb', 5120), 'mimes:'.implode(',', config('transport.uploads.allowed_mimes', ['jpg', 'jpeg', 'png', 'webp', 'pdf']))],
        ]);

        return $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $model): JsonResponse {
            try {
                $attachment = $this->attachments->store($data['file'], 'operations/delivery_evidence', $request->user(), null, [
                    'purpose' => 'delivery_evidence',
                    'attachable_type' => TripStop::class,
                    'attachable_id' => $model->id,
                ]);
            } catch (InvalidArgumentException $e) {
                return ApiResponse::error('validation_error', $e->getMessage(), 422);
            }
            $this->auditLogger->log('trip_stop.evidence_added', $request->user(), $model->company_id, $model);

            return ApiResponse::success(['attachment' => ['id' => $attachment->id]], status: 201);
        }, null, IdempotencyService::uploadFingerprint($data + ['stop' => $model->id]));
    }

    public function downloadEvidence(Request $request, int $trip, int $stop, int $attachment): StreamedResponse|JsonResponse
    {
        if (! $this->access->canReadTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }
        $tripModel = Trip::query()->findOrFail($trip);
        if ($this->access->isDriver($request->user()) && $tripModel->driver_id !== $this->access->driverProfileId($request->user())) {
            return ApiResponse::error('forbidden', 'Trip not assigned to you.', 403);
        }
        $model = TripStop::query()->where('trip_id', $trip)->whereKey($stop)->firstOrFail();

        return $this->attachments->stream(Attachment::query()
            ->where('attachable_type', TripStop::class)
            ->where('attachable_id', $model->id)
            ->whereKey($attachment)
            ->firstOrFail());
    }

    /** Drivers: their own trip while it is in progress. Office: any trip that can still change. */
    private function progressRefusal(Request $request, Trip $trip): ?JsonResponse
    {
        $user = $request->user();
        if ($this->access->isDriver($user)) {
            $own = $trip->driver_id !== null && $trip->driver_id === $this->access->driverProfileId($user);
            if (! $own) {
                return ApiResponse::error('forbidden', 'Trip not assigned to you.', 403);
            }

            return $trip->status === TripStatus::InProgress ? null : ApiResponse::error('trip_not_active', 'Stops can be recorded only while the trip is in progress.', 422);
        }
        if (! $this->access->canManageTrips($user)) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        return $trip->status->allowsMutation() ? null : ApiResponse::error('validation_error', 'Cannot modify stops on terminal trips.', 422);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $partial = false): array
    {
        $required = $partial ? ['sometimes'] : ['nullable'];

        return $request->validate([
            'sequence' => [...$required, 'integer', 'min:1'],
            'trip_load_id' => [...$required, 'integer'],
            'stop_type' => [...($partial ? ['sometimes'] : ['required']), Rule::enum(TripStopType::class)],
            'location_id' => [...$required, 'integer'],
            'location_name_snapshot' => [...$required, 'string', 'max:255'],
            'address' => [...$required, 'string', 'max:500'],
            'planned_at' => [...$required, 'date'],
            'arrived_at' => [...$required, 'date'],
            'departed_at' => [...$required, 'date'],
            'notes' => [...$required, 'string'],
        ]);
    }

    private function assertMutable(Trip $trip): void
    {
        if ($trip->status === TripStatus::Verified || $trip->status === TripStatus::Cancelled) {
            throw new InvalidArgumentException('Cannot modify stops on terminal trips.');
        }
    }
}
