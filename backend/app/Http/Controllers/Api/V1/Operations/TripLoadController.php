<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Shared\Services\IdempotencyService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\Money;
use App\Domain\Shared\Support\TypedNumber;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Trips\Enums\FreightBasis;
use App\Domain\Trips\Enums\LoadPaymentStatus;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripLoad;
use App\Domain\Trips\Services\TripLoadService;
use App\Http\Controllers\Controller;
use App\Http\Resources\Operations\TripLoadResource;
use App\Http\Resources\Operations\TripResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class TripLoadController extends Controller
{
    public function __construct(
        private readonly OperationalAccess $access,
        private readonly TripLoadService $loads,
        private readonly AuditLogger $auditLogger,
        private readonly IdempotencyService $idempotency,
    ) {}

    public function index(Request $request, int $trip): JsonResponse
    {
        if (! $this->access->canReadTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Trip::query()->findOrFail($trip);
        if ($deny = $this->denyDriverForeignTrip($request, $model)) {
            return $deny;
        }

        $rows = TripLoad::query()->where('trip_id', $model->id)->orderBy('sequence')->get();

        return ApiResponse::success([
            'loads' => TripLoadResource::collection($rows)->resolve(),
        ]);
    }

    public function store(Request $request, int $trip): JsonResponse
    {
        if (! $this->access->canManageTrips($request->user()) && ! $this->access->isDriver($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $tripModel = Trip::query()->findOrFail($trip);
        if ($deny = $this->denyDriverForeignTrip($request, $tripModel)) {
            return $deny;
        }

        $data = $this->validated($request);

        // A retried create under the same key returns the first load instead of adding another.
        return $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $tripModel): JsonResponse {
            try {
                $load = $this->loads->create($tripModel, $data, $request->user());
            } catch (InvalidArgumentException $e) {
                return ApiResponse::refused($e);
            }

            $this->auditLogger->log('trip_load.created', $request->user(), $load->company_id, $load);

            return ApiResponse::success([
                'load' => (new TripLoadResource($load))->resolve(),
                'trip' => (new TripResource($load->trip()->first()))->resolve(),
            ], status: 201);
        });
    }

    public function update(Request $request, int $trip, int $load): JsonResponse
    {
        if (! $this->access->canManageTrips($request->user()) && ! $this->access->isDriver($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $tripModel = Trip::query()->findOrFail($trip);
        if ($deny = $this->denyDriverForeignTrip($request, $tripModel)) {
            return $deny;
        }

        $model = TripLoad::query()->where('trip_id', $trip)->whereKey($load)->firstOrFail();
        $data = $this->validated($request, partial: true);

        try {
            $updated = $this->loads->update($model, $data, $request->user());
        } catch (InvalidArgumentException $e) {
            return ApiResponse::refused($e);
        }

        $this->auditLogger->log('trip_load.updated', $request->user(), $updated->company_id, $updated);

        return ApiResponse::success([
            'load' => (new TripLoadResource($updated))->resolve(),
            'trip' => (new TripResource($updated->trip()->first()))->resolve(),
        ]);
    }

    public function destroy(Request $request, int $trip, int $load): JsonResponse
    {
        if (! $this->access->canManageTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = TripLoad::query()->where('trip_id', $trip)->whereKey($load)->firstOrFail();

        try {
            $this->loads->delete($model, $request->user());
        } catch (InvalidArgumentException $e) {
            return ApiResponse::refused($e);
        }

        $this->auditLogger->log('trip_load.deleted', $request->user(), $model->company_id, $model);

        return ApiResponse::success(['deleted' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $partial = false): array
    {
        $request->merge(TypedNumber::cleanFields($request->all(), self::NUMBERS));

        return $request->validate(self::rules($partial));
    }

    /** Fields people type as numbers. */
    public const NUMBERS = ['freight_amount', 'quantity', 'estimated_weight', 'rate', 'distance_km'];

    /**
     * Shared with offline sync so both paths accept the same fields.
     *
     * @return array<string, mixed>
     */
    public static function rules(bool $partial = false): array
    {
        $required = $partial ? ['sometimes'] : ['nullable'];

        return [
            'sequence' => [...$required, 'integer', 'min:1'],
            'origin_location_id' => [...$required, 'integer'],
            'destination_location_id' => [...$required, 'integer'],
            'origin_name_snapshot' => [...$required, 'string', 'max:160'],
            'destination_name_snapshot' => [...$required, 'string', 'max:160'],
            'party_id' => [...$required, 'integer'],
            'material_id' => [...$required, 'integer'],
            'quantity' => [...$required, 'numeric', 'min:0', 'decimal:0,3'],
            'estimated_weight' => [...$required, 'numeric', 'min:0', 'decimal:0,3'],
            'estimated_weight_unit' => [...$required, 'string', 'max:32'],
            'unit' => [...$required, 'string', 'max:32'],
            'freight_basis' => [...$required, Rule::enum(FreightBasis::class)], // optional when freight omitted
            'freight_amount' => [...$required, 'nullable', 'string', 'regex:'.Money::INPUT_PATTERN],
            'rate' => [...$required, 'numeric', 'min:0'],
            'distance_km' => [...$required, 'numeric', 'min:0'],
            'payment_status' => [...$required, Rule::enum(LoadPaymentStatus::class)],
            'payment_method' => [...$required, 'string', 'max:32'],
            'loading_details' => [...$required, 'string'],
            'unloading_details' => [...$required, 'string'],
            'loading_date' => [...$required, 'date'],
            'unloading_date' => [...$required, 'date'],
            'is_empty_travel' => [...$required, 'boolean'],
            'notes' => [...$required, 'string'],
        ];
    }

    private function denyDriverForeignTrip(Request $request, Trip $trip): ?JsonResponse
    {
        if (! $this->access->isDriver($request->user())) {
            return null;
        }

        $driverId = $this->access->driverProfileId($request->user());
        if ($driverId === null || $trip->driver_id !== $driverId) {
            return ApiResponse::error('forbidden', 'Trip not assigned to you.', 403);
        }

        return null;
    }
}
