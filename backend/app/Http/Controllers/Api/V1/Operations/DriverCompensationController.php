<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Fleet\Enums\DriverCompensationType;
use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\DriverCompensationEntry;
use App\Domain\Fleet\Models\DriverCompensationRate;
use App\Domain\Fleet\Services\DriverCompensationService;
use App\Domain\Shared\Services\IdempotencyService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Models\Trip;
use App\Http\Controllers\Controller;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class DriverCompensationController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly OperationalAccess $access,
        private readonly DriverCompensationService $compensation,
        private readonly IdempotencyService $idempotency,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function quote(Request $request): JsonResponse
    {
        if (! $this->access->canManageTrips($request->user()) && ! $this->access->isDriver($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $data = $request->validate([
            'driver_id' => ['required', 'integer'],
            'days' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'departure_date' => ['nullable', 'date'],
            'return_date' => ['nullable', 'date', 'after_or_equal:departure_date'],
            'entry_date' => ['nullable', 'date'],
            'compensation_type' => ['nullable', Rule::enum(DriverCompensationType::class)],
        ]);

        $driver = Driver::query()->findOrFail($data['driver_id']);
        if ($deny = $this->denyForeignDriver($request, $driver)) {
            return $deny;
        }

        $type = $driver->compensation_type
            ?? DriverCompensationType::tryFrom((string) ($data['compensation_type'] ?? ''))
            ?? null;

        if ($type === null) {
            return ApiResponse::error('validation_error', 'Driver compensation type is required.', 422);
        }

        try {
            $timezone = $this->companyTimezone();
            $days = $this->compensation->resolveEligibleDays([
                'days' => $data['days'] ?? null,
                'departure_date' => $data['departure_date'] ?? null,
                'return_date' => $data['return_date'] ?? null,
                'timezone' => $timezone,
            ]);
            $quote = $this->compensation->calculate(
                $driver,
                $type,
                $days,
                (string) ($data['entry_date'] ?? BusinessDate::today()),
            );
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error('validation_error', $e->getMessage(), 422);
        }

        return ApiResponse::success(['compensation_quote' => $quote]);
    }

    public function store(Request $request, int $trip): JsonResponse
    {
        // A driver never records their own pay.
        if (! $this->access->canManageTrips($request->user()) || $this->access->isDriver($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        return $this->idempotency->handle($request, $request->user(), function () use ($request, $trip) {
            $tripModel = Trip::query()->findOrFail($trip);
            if ($deny = $this->denyDriverForeignTrip($request, $tripModel)) {
                return $deny;
            }

            $data = $request->validate([
                'client_uuid' => ['nullable', 'uuid'],
                'driver_id' => ['nullable', 'integer'],
                'days' => ['nullable', 'integer', 'min:1', 'max:65535'],
                'departure_date' => ['nullable', 'date'],
                'return_date' => ['nullable', 'date', 'after_or_equal:departure_date'],
                'entry_date' => ['nullable', 'date'],
                'compensation_type' => ['nullable', Rule::enum(DriverCompensationType::class)],
                'notes' => ['nullable', 'string', 'max:500'],
            ]);

            $driverId = $data['driver_id'] ?? $tripModel->driver_id;
            if ($driverId === null) {
                return ApiResponse::error('validation_error', 'Trip must have a driver for compensation entry.', 422);
            }

            $driver = Driver::query()->findOrFail($driverId);
            if ($deny = $this->denyForeignDriver($request, $driver)) {
                return $deny;
            }

            try {
                $data['timezone'] = $this->companyTimezone();
                $entry = $this->compensation->recordEntry($tripModel, $driver, $data, $request->user());
            } catch (InvalidArgumentException $e) {
                return ApiResponse::error('validation_error', $e->getMessage(), 422);
            }

            $this->auditLogger->log('driver_compensation.created', $request->user(), $entry->company_id, $entry);

            return ApiResponse::success([
                'compensation_entry' => $this->serializeEntry($entry),
            ], status: 201);
        });
    }

    public function index(Request $request, int $trip): JsonResponse
    {
        if (! $this->access->canReadTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $tripModel = Trip::query()->findOrFail($trip);
        if ($deny = $this->denyDriverForeignTrip($request, $tripModel)) {
            return $deny;
        }

        $rows = DriverCompensationEntry::query()
            ->where('trip_id', $tripModel->id)
            // A trip may have changed hands; a driver sees only their own pay.
            ->when($this->access->isDriver($request->user()), fn ($q) => $q->where('driver_id', $this->access->driverProfileId($request->user())))
            ->orderBy('id')
            ->get()
            ->map(fn (DriverCompensationEntry $e) => $this->serializeEntry($e));

        return ApiResponse::success(['compensation_entries' => $rows]);
    }

    public function indexRates(Request $request): JsonResponse
    {
        $driverUser = $this->access->isDriver($request->user());
        if (! $driverUser && ! $this->access->canManageTrips($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }
        $data = $request->validate([
            'driver_id' => ['sometimes', 'integer'],
            'compensation_type' => ['sometimes', Rule::enum(DriverCompensationType::class)],
            'effective_on' => ['sometimes', 'date'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $ownDriverId = $this->access->driverProfileId($request->user());
        if ($driverUser && isset($data['driver_id']) && (int) $data['driver_id'] !== $ownDriverId) {
            return ApiResponse::error('forbidden', 'Drivers can read only their own rates.', 403);
        }
        $query = DriverCompensationRate::query()->orderByDesc('effective_from')->orderByDesc('id');
        if ($driverUser) {
            $query->where(function ($inner) use ($ownDriverId): void {
                $inner->where('driver_id', $ownDriverId)->orWhere('is_company_default', true);
            });
        } elseif (isset($data['driver_id'])) {
            $query->where('driver_id', (int) $data['driver_id']);
        }
        if (isset($data['compensation_type'])) {
            $query->where('compensation_type', $data['compensation_type']);
        }
        if (isset($data['effective_on'])) {
            $on = $data['effective_on'];
            $query->whereDate('effective_from', '<=', $on)
                ->where(function ($inner) use ($on): void {
                    $inner->whereNull('effective_to')->orWhereDate('effective_to', '>=', $on);
                });
        }
        $page = $query->paginate((int) ($data['per_page'] ?? 25));

        return ApiResponse::success([
            'compensation_rates' => collect($page->items())->map(fn (DriverCompensationRate $rate): array => $this->serializeRate($rate))->all(),
            'suggested_seed_defaults' => DriverCompensationService::suggestedSeedDefaults(),
            'defaults_note' => 'Seed defaults apply only when a company has no stored rate. Listing does not overwrite company rates.',
        ], [
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ]);
    }

    public function storeRate(Request $request): JsonResponse
    {
        if (! $this->access->canManageTrips($request->user()) || $this->access->isDriver($request->user())) {
            return ApiResponse::error('forbidden', 'Owner/staff only.', 403);
        }

        $data = $request->validate([
            'driver_id' => ['nullable', 'integer', Rule::exists('drivers', 'id')->where('company_id', $this->tenantContext->companyId())],
            'compensation_type' => ['required', Rule::enum(DriverCompensationType::class)],
            'daily_allowance_amount' => ['nullable', 'string'],
            'daily_wage_amount' => ['nullable', 'string'],
            'max_selectable_days' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'notes' => ['nullable', 'string'],
        ]);

        $rate = DriverCompensationRate::query()->create([
            'company_id' => $this->tenantContext->companyId(),
            'driver_id' => $data['driver_id'] ?? null,
            'compensation_type' => $data['compensation_type'],
            'daily_allowance_amount' => isset($data['daily_allowance_amount'])
                ? Money::normalize($data['daily_allowance_amount'])
                : null,
            'daily_wage_amount' => isset($data['daily_wage_amount'])
                ? Money::normalize($data['daily_wage_amount'])
                : null,
            // ADR-037: no default 7-day business cap.
            'max_selectable_days' => $data['max_selectable_days'] ?? null,
            'effective_from' => $data['effective_from'],
            'effective_to' => $data['effective_to'] ?? null,
            'status' => 'active',
            'is_company_default' => empty($data['driver_id']),
            'notes' => $data['notes'] ?? null,
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        $this->auditLogger->log('driver_compensation_rate.created', $request->user(), $rate->company_id, $rate);

        return ApiResponse::success(['compensation_rate' => $this->serializeRate($rate)], status: 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeEntry(DriverCompensationEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'uuid' => $entry->uuid,
            'client_uuid' => $entry->client_uuid,
            'trip_id' => $entry->trip_id,
            'driver_id' => $entry->driver_id,
            'compensation_type' => EnumValue::toString($entry->compensation_type_snapshot),
            'days' => $entry->days,
            'rate_snapshot' => Money::toApiString($entry->rate_snapshot),
            'amount' => Money::toApiString($entry->amount),
            'configured_max_days_snapshot' => $entry->configured_max_days_snapshot,
            'entry_date' => DateValue::toDateString($entry->entry_date),
            'notes' => $entry->notes,
            'posting_status' => (string) ($entry->posting_status ?: 'unposted'),
            'paid_amount' => Money::toApiString($entry->paid_amount ?? '0'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeRate(DriverCompensationRate $rate): array
    {
        return [
            'id' => $rate->id,
            'driver_id' => $rate->driver_id,
            'compensation_type' => EnumValue::toString($rate->compensation_type),
            'daily_allowance_amount' => $rate->daily_allowance_amount !== null
                ? Money::toApiString($rate->daily_allowance_amount)
                : null,
            'daily_wage_amount' => $rate->daily_wage_amount !== null
                ? Money::toApiString($rate->daily_wage_amount)
                : null,
            'max_selectable_days' => $rate->max_selectable_days,
            'effective_from' => DateValue::toDateString($rate->effective_from),
            'effective_to' => DateValue::toDateString($rate->effective_to),
            'is_company_default' => (bool) $rate->is_company_default,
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

    private function denyForeignDriver(Request $request, Driver $driver): ?JsonResponse
    {
        if (! $this->access->isDriver($request->user())) {
            return null;
        }

        $driverId = $this->access->driverProfileId($request->user());
        if ($driverId === null || (int) $driver->id !== (int) $driverId) {
            return ApiResponse::error('forbidden', 'Not your driver profile.', 403);
        }

        return null;
    }

    private function companyTimezone(): string
    {
        $companyId = $this->tenantContext->companyId();
        if ($companyId === null) {
            return 'Asia/Kolkata';
        }

        $timezone = Company::query()->whereKey($companyId)->value('timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : 'Asia/Kolkata';
    }
}
