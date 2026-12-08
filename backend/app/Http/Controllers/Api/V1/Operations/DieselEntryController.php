<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Fuel\Enums\DieselPaymentMode;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Fuel\Services\DieselEntryService;
use App\Domain\Shared\Exceptions\CodedInvalidArgumentException;
use App\Domain\Shared\Exceptions\DomainConflictException;
use App\Domain\Shared\Services\IdempotencyService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Http\Controllers\Api\V1\Operations\Concerns\PaginatesOperations;
use App\Http\Controllers\Controller;
use App\Http\Resources\Operations\DieselEntryResource;
use App\Policies\DriverEntryPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class DieselEntryController extends Controller
{
    use PaginatesOperations;

    public function __construct(
        private readonly OperationalAccess $access,
        private readonly DieselEntryService $dieselService,
        private readonly IdempotencyService $idempotency,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $this->access->canManageDiesel($request->user()) && ! $this->access->canReadTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $query = DieselEntry::query();

        if ($this->access->isDriver($request->user())) {
            $driverId = $this->access->driverProfileId($request->user());
            $query = DieselEntry::visibleToDriver($driverId);
        }

        if ($request->filled('trip_id')) {
            $query->where('trip_id', $request->integer('trip_id'));
        }
        if ($request->filled('vehicle_id')) {
            $query->where('vehicle_id', $request->integer('vehicle_id'));
        }

        $paginator = $query->with(['trip:id,trip_number', 'payable'])->orderByDesc('filled_on')->orderByDesc('id')->paginate(min(100, max(1, $request->integer('per_page', 20))));

        return ApiResponse::success([
            'diesel_entries' => DieselEntryResource::collection($paginator->items())->resolve(),
        ], $this->paginationMeta($paginator));
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->access->canManageDiesel($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed to create diesel entries.', 403);
        }

        return $this->idempotency->handle($request, $request->user(), function () use ($request) {
            $data = $this->validatedPayload($request);

            try {
                $entry = $this->dieselService->create($data, $request->user());
            } catch (InvalidArgumentException $e) {
                return ApiResponse::error($e instanceof CodedInvalidArgumentException ? $e->errorCode : 'validation_error', $e->getMessage(), 422);
            }

            $this->auditLogger->log('diesel.created', $request->user(), $entry->company_id, $entry);

            return ApiResponse::success([
                'diesel_entry' => (new DieselEntryResource($entry))->resolve(),
            ], status: 201);
        }, function (array $body) use ($request): void {
            if ($this->access->isDriver($request->user()) && isset($body['data']['diesel_entry'])) {
                $entry = DieselEntry::query()->findOrFail($body['data']['diesel_entry']['id']);
                app(DriverEntryPolicy::class)->authorizeDieselWrite($request->user(), [], $entry);
            }
        });
    }

    public function show(Request $request, int $dieselEntry): JsonResponse
    {
        if (! $this->access->canManageDiesel($request->user()) && ! $this->access->canReadTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $entry = DieselEntry::query()->findOrFail($dieselEntry);
        if ($deny = $this->denyDriverForeign($request, $entry)) {
            return $deny;
        }

        return ApiResponse::success([
            'diesel_entry' => (new DieselEntryResource($entry))->resolve(),
        ]);
    }

    public function update(Request $request, int $dieselEntry): JsonResponse
    {
        if (! $this->access->canManageDiesel($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $entry = DieselEntry::query()->findOrFail($dieselEntry);
        if ($deny = $this->denyDriverForeign($request, $entry)) {
            return $deny;
        }

        $data = $this->validatedPayload($request, partial: true);
        $before = $entry->getAttributes();

        try {
            $updated = $this->dieselService->update($entry, $data, $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        } catch (DomainConflictException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status(), $e->details);
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error($e instanceof CodedInvalidArgumentException ? $e->errorCode : 'validation_error', $e->getMessage(), 422);
        }

        $this->auditLogger->log('diesel.updated', $request->user(), $updated->company_id, $updated, AuditLogger::changes(
            $before,
            $updated->getAttributes(),
            ['filled_on', 'litres', 'rate_per_litre', 'amount', 'payment_mode', 'odometer_reading', 'fuel_pump_id', 'trip_id', 'notes'],
        ));

        return ApiResponse::success([
            'diesel_entry' => (new DieselEntryResource($updated))->resolve(),
        ]);
    }

    public function destroy(Request $request, int $dieselEntry): JsonResponse
    {
        if (! $this->access->can($request->user(), 'diesel.manage')) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $entry = DieselEntry::query()->findOrFail($dieselEntry);
        if ($entry->verified_at !== null) {
            return ApiResponse::error('validation_error', 'Verified diesel entries cannot be deleted.', 422);
        }

        $entry->delete();
        $this->auditLogger->log('diesel.archived', $request->user(), $entry->company_id, $entry);

        return ApiResponse::success(['archived' => true]);
    }

    public function verify(Request $request, int $dieselEntry): JsonResponse
    {
        if (! $this->access->can($request->user(), 'diesel.manage')) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $entry = DieselEntry::query()->findOrFail($dieselEntry);
        $verified = $this->dieselService->verify($entry, $request->user());
        $this->auditLogger->log('diesel.verified', $request->user(), $verified->company_id, $verified);

        return ApiResponse::success([
            'diesel_entry' => (new DieselEntryResource($verified))->resolve(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedPayload(Request $request, bool $partial = false): array
    {
        $req = $partial ? ['sometimes'] : ['required'];

        return $request->validate([
            'client_uuid' => ['nullable', 'uuid'],
            'trip_id' => ['nullable', 'integer'],
            'vehicle_id' => [...$req, 'integer'],
            'driver_id' => ['nullable', 'integer'],
            'fuel_pump_id' => [...$req, 'integer'],
            'filled_on' => ['nullable', 'date'],
            'filled_at' => ['nullable', 'date'],
            'litres' => $partial ? ['sometimes', 'string'] : ['required_without:bill_amount', 'string'],
            'bill_amount' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'rate_per_litre' => ['nullable', 'string'],
            'rate_override_reason' => ['nullable', 'string', 'max:500'],
            'odometer_reading' => [...$req, 'numeric', 'min:0'],
            'odometer_correction' => ['nullable', 'boolean'],
            'odometer_correction_reason' => ['nullable', 'string', 'max:500'],
            'is_full_tank' => ['nullable', 'boolean'],
            'payment_mode' => ['nullable', Rule::enum(DieselPaymentMode::class)],
            'receipt_attachment_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:500'],
            'correction_reason' => ['nullable', 'string', 'max:500'],
            'save_rate_to_pump' => ['nullable', 'boolean'],
        ]);
    }

    private function denyDriverForeign(Request $request, DieselEntry $entry): ?JsonResponse
    {
        if (! $this->access->isDriver($request->user())) {
            return null;
        }

        $driverId = $this->access->driverProfileId($request->user());
        if (! DieselEntry::visibleToDriver($driverId)->whereKey($entry->id)->exists()) {
            return ApiResponse::error('forbidden', 'Diesel entry not owned by you.', 403);
        }

        return null;
    }
}
