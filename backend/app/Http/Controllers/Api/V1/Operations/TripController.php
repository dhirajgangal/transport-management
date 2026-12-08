<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Services\AccountingAccess;
use App\Domain\Accounting\Services\DriverAdvanceAccountingService;
use App\Domain\Shared\Exceptions\DomainConflictException;
use App\Domain\Shared\Services\IdempotencyService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Shared\Support\TypedNumber;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Enums\AdvanceKind;
use App\Domain\Trips\Enums\AdvancePaymentMode;
use App\Domain\Trips\Enums\TripStatus;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripAdvance;
use App\Domain\Trips\Models\TripStatusHistory;
use App\Domain\Trips\Services\DriverAdvanceSettlementService;
use App\Domain\Trips\Services\RoundTripReportBuilder;
use App\Domain\Trips\Services\TripContributionService;
use App\Domain\Trips\Services\TripLifecycleService;
use App\Domain\Trips\Services\TripProfitService;
use App\Http\Controllers\Api\V1\Operations\Concerns\PaginatesOperations;
use App\Http\Controllers\Controller;
use App\Http\Resources\Operations\TripAdvanceResource;
use App\Http\Resources\Operations\TripLoadResource;
use App\Http\Resources\Operations\TripResource;
use App\Http\Resources\Operations\TripStopResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class TripController extends Controller
{
    use PaginatesOperations;

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly OperationalAccess $access,
        private readonly TripLifecycleService $lifecycle,
        private readonly TripProfitService $profitService,
        private readonly TripContributionService $contributionService,
        private readonly RoundTripReportBuilder $roundTripReportBuilder,
        private readonly DriverAdvanceSettlementService $advanceSettlementService,
        private readonly IdempotencyService $idempotency,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $this->access->canReadTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed to list trips.', 403);
        }

        $query = Trip::query()->orderByDesc('id');

        if ($this->access->isDriver($request->user())) {
            $driverId = $this->access->driverProfileId($request->user());
            if ($driverId === null) {
                return ApiResponse::success(['trips' => []], $this->emptyPagination());
            }
            $query->where('driver_id', $driverId);
        }

        // Searches only what every reader of a trip may see: number, vehicle and places, never party or freight.
        if (($search = trim($request->string('search')->toString())) !== '') {
            $like = '%'.addcslashes(mb_substr($search, 0, 64), '%_\\').'%';
            $query->where(function ($match) use ($like): void {
                $match->where('trip_number', 'like', $like)
                    ->orWhere('vehicle_registration_snapshot', 'like', $like)
                    ->orWhere('origin_name_snapshot', 'like', $like)
                    ->orWhere('destination_name_snapshot', 'like', $like)
                    ->orWhereHas('loads', fn ($load) => $load
                        ->where('origin_name_snapshot', 'like', $like)
                        ->orWhere('destination_name_snapshot', 'like', $like));
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }
        if ($request->filled('vehicle_id')) {
            $query->where('vehicle_id', $request->integer('vehicle_id'));
        }
        if ($request->filled('driver_id') && ! $this->access->isDriver($request->user())) {
            $query->where('driver_id', $request->integer('driver_id'));
        }
        if ($request->filled('party_id') && $this->access->canReadCommercial($request->user())) {
            $query->where('party_id', $request->integer('party_id'));
        }

        // Loads are fetched only so a trip without its own route can be headed by its load places.
        $paginator = $query->with('routeLoads')->paginate(min(100, max(1, $request->integer('per_page', 20))));

        return ApiResponse::success([
            'trips' => TripResource::collection($paginator->items())->resolve(),
        ], $this->paginationMeta($paginator));
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->access->canManageTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed to create trips.', 403);
        }

        return $this->idempotency->handle($request, $request->user(), function () use ($request) {
            $data = $this->validatedTripPayload($request);

            try {
                $trip = $this->lifecycle->create(
                    $data,
                    $request->user(),
                    (int) $this->tenantContext->companyId(),
                );
            } catch (InvalidArgumentException $e) {
                return ApiResponse::refused($e);
            }

            $this->auditLogger->log('trip.created', $request->user(), $trip->company_id, $trip);

            return ApiResponse::success([
                'trip' => (new TripResource($trip))->resolve(),
            ], status: 201);
        });
    }

    public function show(Request $request, int $trip): JsonResponse
    {
        if (! $this->access->canReadTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed to view trips.', 403);
        }

        $model = Trip::query()->with(['loads', 'stops'])->findOrFail($trip);

        if ($deny = $this->denyDriverForeignTrip($request, $model)) {
            return $deny;
        }

        return ApiResponse::success([
            'trip' => (new TripResource($model))->resolve(),
            'loads' => TripLoadResource::collection($model->loads)->resolve(),
            'stops' => TripStopResource::collection($model->stops)->resolve(),
        ]);
    }

    public function update(Request $request, int $trip): JsonResponse
    {
        if (! $this->access->canManageTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed to update trips.', 403);
        }

        $model = Trip::query()->findOrFail($trip);
        $data = $this->validatedTripPayload($request, partial: true);

        try {
            $updated = $this->lifecycle->update($model, $data, $request->user());
        } catch (InvalidArgumentException $e) {
            return ApiResponse::refused($e);
        }

        $this->auditLogger->log('trip.updated', $request->user(), $updated->company_id, $updated);

        return ApiResponse::success([
            'trip' => (new TripResource($updated))->resolve(),
        ]);
    }

    public function destroy(Request $request, int $trip): JsonResponse
    {
        if (! $this->access->canManageTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed to delete trips.', 403);
        }

        $model = Trip::query()->findOrFail($trip);

        if ($model->status !== TripStatus::Draft) {
            return ApiResponse::error('validation_error', 'Only draft trips can be archived. Cancel instead.', 422);
        }

        $model->delete();
        $this->auditLogger->log('trip.archived', $request->user(), $model->company_id, $model);

        return ApiResponse::success(['archived' => true]);
    }

    public function assign(Request $request, int $trip): JsonResponse
    {
        if (! $this->access->canManageTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $data = $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'driver_id' => ['required', 'integer'],
        ]);

        try {
            $model = $this->lifecycle->assign(
                Trip::query()->findOrFail($trip),
                (int) $data['vehicle_id'],
                (int) $data['driver_id'],
                $request->user(),
            );
        } catch (InvalidArgumentException $e) {
            return ApiResponse::refused($e);
        }

        $this->auditLogger->log('trip.assigned', $request->user(), $model->company_id, $model);

        return ApiResponse::success(['trip' => (new TripResource($model))->resolve()]);
    }

    public function start(Request $request, int $trip): JsonResponse
    {
        return $this->lifecycleAction($request, $trip, 'start');
    }

    public function complete(Request $request, int $trip): JsonResponse
    {
        return $this->lifecycleAction($request, $trip, 'complete');
    }

    public function verify(Request $request, int $trip): JsonResponse
    {
        if (! $this->access->canManageTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        try {
            $model = $this->lifecycle->verify(
                Trip::query()->findOrFail($trip),
                $request->user(),
                $data['reason'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error('validation_error', $e->getMessage(), 422);
        }

        $this->auditLogger->log('trip.verified', $request->user(), $model->company_id, $model);

        return ApiResponse::success(['trip' => (new TripResource($model))->resolve()]);
    }

    public function cancel(Request $request, int $trip): JsonResponse
    {
        if (! $this->access->canManageTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            $model = $this->lifecycle->cancel(
                Trip::query()->findOrFail($trip),
                $request->user(),
                $data['reason'],
            );
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error('validation_error', $e->getMessage(), 422);
        }

        $this->auditLogger->log('trip.cancelled', $request->user(), $model->company_id, $model, [
            'reason' => $data['reason'],
        ]);

        return ApiResponse::success(['trip' => (new TripResource($model))->resolve()]);
    }

    public function statusHistory(Request $request, int $trip): JsonResponse
    {
        if (! $this->access->canReadTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Trip::query()->findOrFail($trip);
        if ($deny = $this->denyDriverForeignTrip($request, $model)) {
            return $deny;
        }

        $rows = TripStatusHistory::query()
            ->where('trip_id', $model->id)
            ->orderBy('id')
            ->get()
            ->map(fn (TripStatusHistory $h) => [
                'id' => $h->id,
                'from_status' => EnumValue::toString($h->from_status),
                'to_status' => EnumValue::toString($h->to_status),
                'reason' => $h->reason,
                'changed_by' => $h->changed_by,
                'created_at' => DateValue::toIso8601($h->created_at),
            ]);

        return ApiResponse::success(['status_history' => $rows]);
    }

    public function profitPreview(Request $request, int $trip): JsonResponse
    {
        if (! $this->access->canReadProfit($request->user())) {
            return ApiResponse::error('forbidden', 'Profit preview requires reports.profit.read.', 403);
        }

        $model = Trip::query()->findOrFail($trip);
        $preview = $this->profitService->preview($model);

        return ApiResponse::success(['profit_preview' => $preview]);
    }

    public function contributionPreview(Request $request, int $trip): JsonResponse
    {
        if (! $this->access->canReadProfit($request->user())) {
            return ApiResponse::error('forbidden', 'Contribution preview requires reports.profit.read.', 403);
        }

        $model = Trip::query()->findOrFail($trip);

        return ApiResponse::success([
            'contribution_preview' => $this->contributionService->preview($model),
        ]);
    }

    /**
     * Grouped round-trip report data contract (ADR-034). Excel binary export is Phase 4F+.
     */
    public function roundTripReport(Request $request, int $trip): JsonResponse
    {
        if (! $this->access->canReadProfit($request->user())) {
            return ApiResponse::error('forbidden', 'Round-trip report requires reports.profit.read.', 403);
        }

        $model = Trip::query()->findOrFail($trip);

        return ApiResponse::success([
            'round_trip_report' => $this->roundTripReportBuilder->build($model),
        ]);
    }

    public function advanceSettlementPreview(Request $request, int $trip): JsonResponse
    {
        if (! $this->access->canReadCommercial($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Trip::query()->findOrFail($trip);

        return ApiResponse::success([
            'advance_settlement' => $this->advanceSettlementService->preview($model),
        ]);
    }

    public function returnAdvance(Request $request, int $trip): JsonResponse
    {
        if (! $this->access->canManageTrips($request->user()) || ! $this->access->canReadCommercial($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $data = $request->validate([
            'amount' => ['required', 'string'],
            'event_date' => ['required', 'date'],
            'payment_mode' => ['nullable', 'string', 'max:32'],
            'payment_account_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        // A retried request under the same key records the money once.
        return $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $trip): JsonResponse {
            $posted = $this->advanceSettlementService->isPosted($trip);
            // After posting, a return goes straight to the books, so it needs the posting permission.
            if ($posted && ! app(AccountingAccess::class)->canManagePhase4E($request->user(), 'driver_settlements')) {
                return ApiResponse::error('forbidden', 'The settlement is posted. Manage permission required.', 403);
            }
            try {
                $model = Trip::query()->findOrFail($trip);
                $settlement = $posted
                    ? app(DriverAdvanceAccountingService::class)->postLaterReturn($model, $data, $request->user())
                    : $this->advanceSettlementService->recordReturn($model, $data, $request->user());
            } catch (InvalidArgumentException $e) {
                return ApiResponse::error('validation_error', $e->getMessage(), 422);
            } catch (AccountingException $e) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
            }

            $this->auditLogger->log('trip.advance_returned', $request->user(), $settlement->company_id, $settlement);

            return ApiResponse::success([
                'advance_settlement' => $this->advanceSettlementService->preview(Trip::query()->findOrFail($trip)),
            ]);
        });
    }

    public function storeAdvance(Request $request, int $trip): JsonResponse
    {
        if (! $this->access->canManageTrips($request->user()) || ! $this->access->canReadCommercial($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed to record advances.', 403);
        }

        return $this->idempotency->handle($request, $request->user(), function () use ($request, $trip) {
            $model = Trip::query()->findOrFail($trip);
            if ($model->status === TripStatus::Cancelled) {
                return ApiResponse::error('validation_error', 'Cannot add advance to cancelled trip.', 422);
            }

            $data = $request->validate([
                'amount' => ['required', 'string'],
                'payment_mode' => ['nullable', Rule::enum(AdvancePaymentMode::class)],
                'advance_kind' => ['nullable', Rule::enum(AdvanceKind::class)],
                'driver_id' => ['nullable', 'integer'],
                'advance_date' => ['required', 'date'],
                'notes' => ['nullable', 'string', 'max:500'],
            ]);

            try {
                $amount = Money::normalize($data['amount']);
            } catch (InvalidArgumentException $e) {
                return ApiResponse::error('validation_error', $e->getMessage(), 422);
            }

            $existingCount = TripAdvance::query()->where('trip_id', $model->id)->count();
            $kind = $data['advance_kind']
                ?? ($existingCount > 0 ? AdvanceKind::Additional->value : AdvanceKind::Initial->value);

            $advance = TripAdvance::query()->create([
                'company_id' => $model->company_id,
                'trip_id' => $model->id,
                'driver_id' => $data['driver_id'] ?? $model->driver_id,
                'advance_kind' => $kind,
                'amount' => $amount,
                'payment_mode' => $data['payment_mode'] ?? AdvancePaymentMode::Cash->value,
                'advance_date' => $data['advance_date'],
                'notes' => $data['notes'] ?? null,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);

            $this->advanceSettlementService->recordAdvanceEvent($advance, $request->user());
            $this->auditLogger->log('trip.advance_created', $request->user(), $model->company_id, $advance);

            return ApiResponse::success([
                'advance' => (new TripAdvanceResource($advance))->resolve(),
                'advance_settlement' => $this->advanceSettlementService->preview($model->fresh()),
            ], status: 201);
        });
    }

    public function listAdvances(Request $request, int $trip): JsonResponse
    {
        if (! $this->access->canReadTrips($request->user()) || ! $this->access->canReadCommercial($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Trip::query()->findOrFail($trip);
        $rows = TripAdvance::query()->where('trip_id', $model->id)->orderByDesc('id')->get();

        return ApiResponse::success([
            'advances' => TripAdvanceResource::collection($rows)->resolve(),
        ]);
    }

    private function lifecycleAction(Request $request, int $trip, string $action): JsonResponse
    {
        $model = Trip::query()->findOrFail($trip);

        $isDriver = $this->access->isDriver($request->user());
        if ($isDriver) {
            if (! $this->access->canUpdateOwnTripStatus($request->user())) {
                return ApiResponse::error('forbidden', 'Not allowed.', 403);
            }
            if ($deny = $this->denyDriverForeignTrip($request, $model)) {
                return $deny;
            }
            if (! in_array($action, ['start', 'complete'], true)) {
                return ApiResponse::error('forbidden', 'Drivers may only start or complete own trips.', 403);
            }
        } elseif (! $this->access->canManageTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $data = $request->validate([
            'odometer_start' => ['nullable', 'numeric', 'min:0'],
            'odometer_end' => ['nullable', 'numeric', 'min:0'],
            'reason' => ['nullable', 'string', 'max:500'],
            'opening_tank_litres' => ['nullable', 'numeric', 'min:0'],
            'closing_tank_litres' => ['nullable', 'numeric', 'min:0'],
            'requested_method' => ['nullable', 'string', 'in:tank_balance,full_tank_to_full_tank,purchased_fuel_estimate'],
            'opening_full_tank_diesel_entry_id' => ['nullable', 'integer'],
            'closing_full_tank_diesel_entry_id' => ['nullable', 'integer'],
            'opening_photo_attachment_id' => ['nullable', 'integer'],
            'closing_photo_attachment_id' => ['nullable', 'integer'],
        ]);

        try {
            $updated = match ($action) {
                'start' => $this->lifecycle->start(
                    $model,
                    $request->user(),
                    isset($data['odometer_start']) ? (string) $data['odometer_start'] : null,
                    $data['reason'] ?? null,
                ),
                'complete' => $this->lifecycle->complete(
                    $model,
                    $request->user(),
                    isset($data['odometer_end']) ? (string) $data['odometer_end'] : null,
                    $data['reason'] ?? null,
                    array_filter([
                        'opening_tank_litres' => $data['opening_tank_litres'] ?? null,
                        'closing_tank_litres' => $data['closing_tank_litres'] ?? null,
                        'requested_method' => $data['requested_method'] ?? null,
                        'opening_full_tank_diesel_entry_id' => $data['opening_full_tank_diesel_entry_id'] ?? null,
                        'closing_full_tank_diesel_entry_id' => $data['closing_full_tank_diesel_entry_id'] ?? null,
                        'opening_photo_attachment_id' => $data['opening_photo_attachment_id'] ?? null,
                        'closing_photo_attachment_id' => $data['closing_photo_attachment_id'] ?? null,
                    ], fn ($v) => $v !== null),
                ),
                default => throw new InvalidArgumentException('Unknown action.'),
            };
        } catch (DomainConflictException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status(), $e->details);
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error('validation_error', $e->getMessage(), 422);
        }

        $this->auditLogger->log('trip.'.$action, $request->user(), $updated->company_id, $updated);

        return ApiResponse::success(['trip' => (new TripResource($updated))->resolve()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedTripPayload(Request $request, bool $partial = false): array
    {
        $request->merge(TypedNumber::cleanFields($request->all(), self::NUMBERS));

        return $request->validate(self::rules($partial));
    }

    /** Fields people type as numbers. */
    public const NUMBERS = ['freight_amount', 'material_quantity'];

    /**
     * Shared with offline sync so both paths accept the same fields.
     *
     * @return array<string, mixed>
     */
    public static function rules(bool $partial = false): array
    {
        $required = $partial ? ['sometimes'] : ['nullable'];

        return [
            'client_uuid' => [...$required, 'uuid'],
            'branch_id' => [...$required, 'integer'],
            'vehicle_id' => [...$required, 'integer'],
            'driver_id' => [...$required, 'integer'],
            'party_id' => [...$required, 'integer'],
            'route_id' => [...$required, 'integer'],
            'material_id' => [...$required, 'integer'],
            'origin_location_id' => [...$required, 'integer'],
            'destination_location_id' => [...$required, 'integer'],
            'planned_start_date' => [...$required, 'date'],
            'planned_end_date' => [...$required, 'date'],
            'material_quantity' => [...$required, 'numeric', 'min:0'],
            'material_unit' => [...$required, 'string', 'max:32'],
            'payment_method' => [...$required, 'string', 'max:32'],
            'loading_details' => [...$required, 'string'],
            'unloading_details' => [...$required, 'string'],
            'freight_amount' => [...$required, 'string', 'regex:'.Money::INPUT_PATTERN],
            'notes' => [...$required, 'string'],
            'correction_reason' => ['nullable', 'string', 'max:500'],
            // Read by update only, to correct a reading recorded at start or finish.
            'odometer_start' => ['nullable', 'numeric', 'min:0'],
            'odometer_end' => ['nullable', 'numeric', 'min:0'],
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

    /**
     * @return array{pagination: array{current_page: int, per_page: int, total: int, last_page: int}}
     */
    private function emptyPagination(): array
    {
        return [
            'pagination' => [
                'current_page' => 1,
                'per_page' => 20,
                'total' => 0,
                'last_page' => 1,
            ],
        ];
    }
}
