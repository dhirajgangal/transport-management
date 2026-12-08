<?php

namespace App\Http\Controllers\Api\V1\Masters;

use App\Domain\Fuel\Models\FuelPump;
use App\Domain\Fuel\Models\FuelPumpRate;
use App\Domain\Fuel\Services\DieselEntryService;
use App\Domain\Fuel\Services\FuelPumpRateService;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\MasterAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Api\V1\Masters\Concerns\ArchivesMasters;
use App\Http\Controllers\Api\V1\Masters\Concerns\PaginatesMasters;
use App\Http\Controllers\Controller;
use App\Http\Resources\Masters\FuelPumpResource;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class FuelPumpController extends Controller
{
    use ArchivesMasters;
    use PaginatesMasters;

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly MasterAccess $masterAccess,
        private readonly AuditLogger $auditLogger,
        private readonly FuelPumpRateService $rateService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $membership = $this->masterAccess->membershipFor($request->user());
        if ($membership === null || (! $membership->can('masters.read') && ! $membership->can('masters.manage') && ! $membership->can('masters.pumps.read'))) {
            return ApiResponse::error('forbidden', 'Not allowed to list fuel pumps.', 403);
        }

        $query = FuelPump::query();

        if ($search = $request->string('search')->toString()) {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('mobile', 'like', '%'.$search.'%')
                    ->orWhere('city', 'like', '%'.$search.'%');
            });
        }

        if ($refused = $this->applyStatusFilter($request, $query)) {
            return $refused;
        }

        $paginator = $query->orderBy('name')->paginate(min(100, max(1, $request->integer('per_page', 20))));

        return ApiResponse::success([
            'fuel_pumps' => FuelPumpResource::collection($paginator->items())->resolve(),
        ], $this->paginationMeta($paginator));
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $data = $this->validatePump($request);
        $pump = FuelPump::query()->create([
            ...$data,
            'company_id' => $this->tenantContext->companyId(),
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        if (! empty($data['current_diesel_rate'])) {
            $this->rateService->addRate(
                $pump,
                (string) $data['current_diesel_rate'],
                now(),
                $request->user(),
                'Initial rate on pump create',
            );
            $pump->refresh();
        }

        $this->auditLogger->log('fuel_pump.created', $request->user(), $pump->company_id, $pump);

        return ApiResponse::success([
            'fuel_pump' => (new FuelPumpResource($pump))->resolve(),
        ], status: 201);
    }

    public function show(Request $request, int $fuelPump): JsonResponse
    {
        $membership = $this->masterAccess->membershipFor($request->user());
        if ($membership === null || (! $membership->can('masters.read') && ! $membership->can('masters.manage') && ! $membership->can('masters.pumps.read'))) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = FuelPump::query()->withTrashed($this->masterAccess->canManage($request->user()))->findOrFail($fuelPump);

        return ApiResponse::success([
            'fuel_pump' => (new FuelPumpResource($model))->resolve(),
        ]);
    }

    public function update(Request $request, int $fuelPump): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = FuelPump::query()->findOrFail($fuelPump);
        $data = $this->validatePump($request, partial: true);

        // Do not silently overwrite rate history via current_diesel_rate on update.
        unset($data['current_diesel_rate']);

        $model->fill([...$data, 'updated_by' => $request->user()->id])->save();
        $this->auditLogger->log('fuel_pump.updated', $request->user(), $model->company_id, $model);

        return ApiResponse::success([
            'fuel_pump' => (new FuelPumpResource($model->fresh()))->resolve(),
        ]);
    }

    public function restore(Request $request, int $fuelPump): JsonResponse
    {
        return $this->restoreArchived($request, FuelPump::class, $fuelPump, 'name', 'fuel_pump.restored');
    }

    public function archive(Request $request, int $fuelPump): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = FuelPump::query()->findOrFail($fuelPump);
        $model->forceFill(['status' => MasterStatus::Archived])->save();
        $model->delete();
        $this->auditLogger->log('fuel_pump.archived', $request->user(), $model->company_id, $model);

        return ApiResponse::success(['archived' => true]);
    }

    public function rates(Request $request, int $fuelPump): JsonResponse
    {
        $membership = $this->masterAccess->membershipFor($request->user());
        if ($membership === null || (! $membership->can('masters.read') && ! $membership->can('masters.manage') && ! $membership->can('masters.pumps.read'))) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $pump = FuelPump::query()->findOrFail($fuelPump);
        $rates = FuelPumpRate::query()
            ->where('fuel_pump_id', $pump->id)
            ->orderByDesc('effective_at')
            ->limit(200)
            ->get()
            ->map(fn (FuelPumpRate $rate) => [
                'id' => $rate->id,
                'rate_per_litre' => Money::toApiString($rate->rate_per_litre),
                'effective_at' => DateValue::toIso8601($rate->effective_at),
                'created_by' => $rate->created_by,
                'notes' => $rate->notes,
            ]);

        return ApiResponse::success(['rates' => $rates]);
    }

    public function storeRate(Request $request, int $fuelPump): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $data = $request->validate([
            'rate_per_litre' => ['required', 'numeric', 'gt:0'],
            'effective_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $pump = FuelPump::query()->findOrFail($fuelPump);

        try {
            $rate = $this->rateService->addRate(
                $pump,
                (string) $data['rate_per_litre'],
                Carbon::parse($data['effective_at']),
                $request->user(),
                $data['notes'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error('rate_conflict', $e->getMessage(), 422);
        }

        $this->auditLogger->log('fuel_pump.rate_added', $request->user(), $pump->company_id, $rate);

        return ApiResponse::success([
            'rate' => [
                'id' => $rate->id,
                'rate_per_litre' => Money::toApiString($rate->rate_per_litre),
                'effective_at' => DateValue::toIso8601($rate->effective_at),
            ],
            'fuel_pump' => (new FuelPumpResource($pump->fresh()))->resolve(),
        ], status: 201);
    }

    public function applicableRate(Request $request, int $fuelPump): JsonResponse
    {
        $membership = $this->masterAccess->membershipFor($request->user());
        if ($membership === null || (! $membership->can('masters.read') && ! $membership->can('masters.manage') && ! $membership->can('masters.pumps.read'))) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $data = $request->validate([
            'at' => ['required_without:date', 'date'],
            'date' => ['required_without:at', 'date_format:Y-m-d'],
        ]);

        $pump = FuelPump::query()->findOrFail($fuelPump);
        // `date` answers what a diesel entry on that business date would use.
        if (isset($data['date'])) {
            $diesel = app(DieselEntryService::class);
            $onDate = $diesel->rateForDate($pump, $data['date']);

            return ApiResponse::success([
                'rate' => $onDate === null ? null : ['rate_per_litre' => Money::toApiString($onDate)],
                // Only a suggestion for the rate on the bill; the pump's rate history is unchanged.
                'last_paid' => $onDate === null ? $diesel->lastPaidRate($pump, $data['date']) : null,
            ]);
        }
        $rate = $this->rateService->applicableRate($pump, Carbon::parse($data['at']));

        return ApiResponse::success([
            'rate' => $rate ? [
                'id' => $rate->id,
                'rate_per_litre' => Money::toApiString($rate->rate_per_litre),
                'effective_at' => DateValue::toIso8601($rate->effective_at),
            ] : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePump(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$required, 'string', 'max:160'],
            'contact_person' => ['nullable', 'string', 'max:160'],
            'mobile' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'pin_code' => ['nullable', 'string', 'max:12'],
            'location_id' => ['nullable', 'integer'],
            'current_diesel_rate' => ['nullable', 'numeric', 'gt:0'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'opening_payable_balance' => ['nullable', 'numeric'],
            'opening_balance_date' => ['nullable', 'date'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string'],
            'status' => ['sometimes', Rule::enum(MasterStatus::class)],
        ]);
    }
}
