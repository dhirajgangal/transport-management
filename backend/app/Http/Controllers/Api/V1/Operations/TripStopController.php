<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Fleet\Models\Location;
use App\Domain\Shared\Support\ApiResponse;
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

class TripStopController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly OperationalAccess $access,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request, int $trip): JsonResponse
    {
        if (! $this->access->canReadTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Trip::query()->findOrFail($trip);
        $rows = TripStop::query()->where('trip_id', $model->id)->orderBy('sequence')->get();

        return ApiResponse::success([
            'stops' => TripStopResource::collection($rows)->resolve(),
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
    }

    public function update(Request $request, int $trip, int $stop): JsonResponse
    {
        if (! $this->access->canManageTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $tripModel = Trip::query()->findOrFail($trip);
        $this->assertMutable($tripModel);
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
        $this->assertMutable($tripModel);
        $model = TripStop::query()->where('trip_id', $trip)->whereKey($stop)->firstOrFail();
        $model->delete();
        $this->auditLogger->log('trip_stop.deleted', $request->user(), $model->company_id, $model);

        return ApiResponse::success(['deleted' => true]);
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
