<?php

namespace App\Http\Controllers\Api\V1\Masters;

use App\Domain\Fleet\Enums\ExpenseClassification;
use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\ExpenseCategory;
use App\Domain\Fleet\Models\Location;
use App\Domain\Fleet\Models\Material;
use App\Domain\Fleet\Models\Partner;
use App\Domain\Fleet\Models\Route as FleetRoute;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehicleType;
use App\Domain\Fuel\Models\FuelPump;
use App\Domain\Parties\Models\Party;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\MasterAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Api\V1\Masters\Concerns\ArchivesMasters;
use App\Http\Controllers\Api\V1\Masters\Concerns\PaginatesMasters;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupportingMasterController extends Controller
{
    use ArchivesMasters;
    use PaginatesMasters;

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly MasterAccess $masterAccess,
        private readonly AuditLogger $auditLogger,
    ) {}

    // —— Vehicle types ——

    public function vehicleTypesIndex(Request $request): JsonResponse
    {
        return $this->indexMaster($request, VehicleType::class, 'vehicle_types', ['name', 'code']);
    }

    public function vehicleTypesStore(Request $request): JsonResponse
    {
        return $this->storeMaster($request, VehicleType::class, 'vehicle_type', [
            'name' => ['required', 'string', 'max:120', Rule::unique('vehicle_types', 'name')->where('company_id', $this->tenantContext->companyId())],
            'code' => ['nullable', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:500'],
            'status' => ['sometimes', Rule::enum(MasterStatus::class)],
        ], 'vehicle_type.created');
    }

    public function vehicleTypesUpdate(Request $request, int $vehicleType): JsonResponse
    {
        return $this->updateMaster($request, VehicleType::class, $vehicleType, 'vehicle_type', [
            'name' => ['sometimes', 'string', 'max:120', Rule::unique('vehicle_types', 'name')->where('company_id', $this->tenantContext->companyId())->ignore($vehicleType)],
            'code' => ['nullable', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:500'],
            'status' => ['sometimes', Rule::enum(MasterStatus::class)],
        ], 'vehicle_type.updated');
    }

    public function vehicleTypesRestore(Request $request, int $vehicleType): JsonResponse
    {
        return $this->restoreArchived($request, VehicleType::class, $vehicleType, 'name', 'vehicle_type.restored');
    }

    public function vehicleTypesArchive(Request $request, int $vehicleType): JsonResponse
    {
        return $this->archiveMaster($request, VehicleType::class, $vehicleType, 'vehicle_type.archived');
    }

    // —— Expense categories ——

    public function expenseCategoriesIndex(Request $request): JsonResponse
    {
        if ($this->denyDriversAndUnauthorized($request)) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $query = ExpenseCategory::query();
        if ($request->filled('classification')) {
            $query->where('classification', $request->string('classification')->toString());
        }
        if ($refused = $this->applyStatusFilter($request, $query)) {
            return $refused;
        }
        if ($search = $request->string('search')->toString()) {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', '%'.$search.'%')->orWhere('code', 'like', '%'.$search.'%');
            });
        }

        $paginator = $query->orderBy('classification')->orderBy('name')
            ->paginate(min(100, max(1, $request->integer('per_page', 50))));

        return ApiResponse::success([
            'expense_categories' => $paginator->getCollection()->map(fn (ExpenseCategory $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'localized_name' => $c->translation_key ? __($c->translation_key) : $c->name,
                'code' => $c->code,
                'classification' => EnumValue::toString($c->classification),
                'entry_mode' => EnumValue::toString($c->entry_mode),
                'requires_description' => (bool) $c->requires_description,
                'requires_custom_name' => (bool) $c->requires_custom_name,
                'is_compensation_related' => (bool) $c->is_compensation_related,
                'is_system' => $c->is_system,
                'translation_key' => $c->translation_key,
                'status' => EnumValue::toString($c->status),
            ])->all(),
        ], $this->paginationMeta($paginator));
    }

    public function expenseCategoriesStore(Request $request): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $companyId = $this->tenantContext->companyId();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => [
                'required',
                'string',
                'max:64',
                'alpha_dash',
                // Archived categories keep their code, so it stays taken until they are restored.
                Rule::unique('expense_categories', 'code')->where('company_id', $companyId),
            ],
            'classification' => ['required', Rule::enum(ExpenseClassification::class)],
            'status' => ['sometimes', Rule::enum(MasterStatus::class)],
        ]);

        $category = ExpenseCategory::query()->create([
            ...$data,
            'company_id' => $companyId,
            'is_system' => false,
            'translation_key' => null,
        ]);

        $this->auditLogger->log('expense_category.created', $request->user(), $companyId, $category);

        return ApiResponse::success([
            'expense_category' => [
                'id' => $category->id,
                'name' => $category->name,
                'code' => $category->code,
                'classification' => EnumValue::toString($category->classification),
                'is_system' => false,
                'status' => EnumValue::toString($category->status),
            ],
        ], status: 201);
    }

    public function expenseCategoriesUpdate(Request $request, int $expenseCategory): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = ExpenseCategory::query()->findOrFail($expenseCategory);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'status' => ['sometimes', Rule::enum(MasterStatus::class)],
            'classification' => ['sometimes', Rule::enum(ExpenseClassification::class)],
        ]);

        // Preserve system codes; allow renaming custom only display name for system cats.
        if ($model->is_system) {
            unset($data['classification']);
        }

        $model->fill($data)->save();
        $this->auditLogger->log('expense_category.updated', $request->user(), $model->company_id, $model);

        return ApiResponse::success([
            'expense_category' => [
                'id' => $model->id,
                'name' => $model->name,
                'code' => $model->code,
                'classification' => EnumValue::toString($model->classification),
                'is_system' => $model->is_system,
                'status' => EnumValue::toString($model->status),
            ],
        ]);
    }

    public function expenseCategoriesRestore(Request $request, int $expenseCategory): JsonResponse
    {
        return $this->restoreArchived($request, ExpenseCategory::class, $expenseCategory, 'code', 'expense_category.restored');
    }

    public function expenseCategoriesArchive(Request $request, int $expenseCategory): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = ExpenseCategory::query()->findOrFail($expenseCategory);
        // Never hard-delete; archive even system categories (soft).
        $model->forceFill(['status' => MasterStatus::Archived])->save();
        $model->delete();
        $this->auditLogger->log('expense_category.archived', $request->user(), $model->company_id, $model);

        return ApiResponse::success(['archived' => true]);
    }

    // —— Locations ——

    public function locationsIndex(Request $request): JsonResponse
    {
        return $this->indexMaster($request, Location::class, 'locations', ['name', 'city', 'state']);
    }

    public function locationsStore(Request $request): JsonResponse
    {
        return $this->storeMaster($request, Location::class, 'location', [
            'name' => ['required', 'string', 'max:160'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'pin_code' => ['nullable', 'string', 'max:12'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'notes' => ['nullable', 'string'],
            'status' => ['sometimes', Rule::enum(MasterStatus::class)],
        ], 'location.created');
    }

    public function locationsUpdate(Request $request, int $location): JsonResponse
    {
        return $this->updateMaster($request, Location::class, $location, 'location', [
            'name' => ['sometimes', 'string', 'max:160'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'pin_code' => ['nullable', 'string', 'max:12'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'notes' => ['nullable', 'string'],
            'status' => ['sometimes', Rule::enum(MasterStatus::class)],
        ], 'location.updated');
    }

    public function locationsRestore(Request $request, int $location): JsonResponse
    {
        return $this->restoreArchived($request, Location::class, $location, 'name', 'location.restored');
    }

    public function locationsArchive(Request $request, int $location): JsonResponse
    {
        return $this->archiveMaster($request, Location::class, $location, 'location.archived');
    }

    // —— Routes ——

    public function routesIndex(Request $request): JsonResponse
    {
        if ($this->denyDriversAndUnauthorized($request)) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $query = FleetRoute::query()->with(['origin:id,name', 'destination:id,name']);
        if ($search = $request->string('search')->toString()) {
            $query->where('name', 'like', '%'.$search.'%');
        }
        if ($refused = $this->applyStatusFilter($request, $query)) {
            return $refused;
        }

        $paginator = $query->orderBy('name')->paginate(min(100, max(1, $request->integer('per_page', 20))));

        return ApiResponse::success([
            'routes' => $paginator->getCollection()->map(fn (FleetRoute $r) => $this->serializeRoute($r))->all(),
        ], $this->paginationMeta($paginator));
    }

    public function routesStore(Request $request): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'origin_location_id' => ['required', 'integer'],
            'destination_location_id' => ['required', 'integer', 'different:origin_location_id'],
            'estimated_distance_km' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
            'status' => ['sometimes', Rule::enum(MasterStatus::class)],
        ]);

        // Ensure locations belong to company (global scope).
        Location::query()->findOrFail($data['origin_location_id']);
        Location::query()->findOrFail($data['destination_location_id']);

        $route = FleetRoute::query()->create([
            ...$data,
            'company_id' => $this->tenantContext->companyId(),
        ]);

        $this->auditLogger->log('route.created', $request->user(), $route->company_id, $route);

        return ApiResponse::success([
            'route' => $this->serializeRoute($route->load(['origin:id,name', 'destination:id,name'])),
        ], status: 201);
    }

    public function routesUpdate(Request $request, int $route): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = FleetRoute::query()->findOrFail($route);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'origin_location_id' => ['sometimes', 'integer'],
            'destination_location_id' => ['sometimes', 'integer'],
            'estimated_distance_km' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
            'status' => ['sometimes', Rule::enum(MasterStatus::class)],
        ]);

        $model->fill($data)->save();
        $this->auditLogger->log('route.updated', $request->user(), $model->company_id, $model);

        return ApiResponse::success([
            'route' => $this->serializeRoute($model->fresh(['origin:id,name', 'destination:id,name'])),
        ]);
    }

    public function routesRestore(Request $request, int $route): JsonResponse
    {
        return $this->restoreArchived($request, FleetRoute::class, $route, 'name', 'route.restored');
    }

    public function routesArchive(Request $request, int $route): JsonResponse
    {
        return $this->archiveMaster($request, FleetRoute::class, $route, 'route.archived');
    }

    // —— Materials ——

    public function materialsIndex(Request $request): JsonResponse
    {
        return $this->indexMaster($request, Material::class, 'materials', ['name']);
    }

    public function materialsStore(Request $request): JsonResponse
    {
        return $this->storeMaster($request, Material::class, 'material', [
            'name' => ['required', 'string', 'max:160', Rule::unique('materials', 'name')->where('company_id', $this->tenantContext->companyId())],
            'unit' => ['required', 'string', 'max:32'],
            'description' => ['nullable', 'string', 'max:500'],
            'status' => ['sometimes', Rule::enum(MasterStatus::class)],
        ], 'material.created');
    }

    public function materialsUpdate(Request $request, int $material): JsonResponse
    {
        return $this->updateMaster($request, Material::class, $material, 'material', [
            'name' => ['sometimes', 'string', 'max:160', Rule::unique('materials', 'name')->where('company_id', $this->tenantContext->companyId())->ignore($material)],
            'unit' => ['sometimes', 'string', 'max:32'],
            'description' => ['nullable', 'string', 'max:500'],
            'status' => ['sometimes', Rule::enum(MasterStatus::class)],
        ], 'material.updated');
    }

    public function materialsRestore(Request $request, int $material): JsonResponse
    {
        return $this->restoreArchived($request, Material::class, $material, 'name', 'material.restored');
    }

    public function materialsArchive(Request $request, int $material): JsonResponse
    {
        return $this->archiveMaster($request, Material::class, $material, 'material.archived');
    }

    // —— Dropdown options ——

    public function dropdowns(Request $request): JsonResponse
    {
        if (! $this->masterAccess->canRead($request->user()) && ! $this->masterAccess->canManage($request->user())) {
            $membership = $this->masterAccess->membershipFor($request->user());
            if ($membership === null || ! $membership->can('masters.pumps.read')) {
                return ApiResponse::error('forbidden', 'Not allowed.', 403);
            }
        }

        $isDriver = $this->masterAccess->isDriver($request->user());

        $payload = [
            'vehicle_types' => VehicleType::query()->where('status', MasterStatus::Active)->orderBy('name')->get(['id', 'name']),
            'fuel_pumps' => FuelPump::query()->where('status', MasterStatus::Active)->orderBy('name')->get(['id', 'name', 'current_diesel_rate']),
            'expense_categories' => $isDriver
                ? ExpenseCategory::query()->where('status', MasterStatus::Active)->where('classification', ExpenseClassification::Trip)->orderBy('name')->get(['id', 'name', 'code', 'classification'])
                : ExpenseCategory::query()->where('status', MasterStatus::Active)->orderBy('name')->get(['id', 'name', 'code', 'classification']),
        ];

        if (! $isDriver) {
            $payload['parties'] = Party::query()->where('status', MasterStatus::Active)->orderBy('name')->limit(500)->get(['id', 'name', 'mobile']);
            $payload['partners'] = Partner::query()->where('status', MasterStatus::Active)->orderBy('name')->get(['id', 'name']);
            $payload['drivers'] = Driver::query()->where('employment_status', 'active')->orderBy('name')->get(['id', 'name', 'mobile']);
            $payload['vehicles'] = Vehicle::query()->where('status', MasterStatus::Active)->orderBy('registration_number')->get(['id', 'registration_number']);
            $payload['locations'] = Location::query()->where('status', MasterStatus::Active)->orderBy('name')->get(['id', 'name', 'city']);
            $payload['materials'] = Material::query()->where('status', MasterStatus::Active)->orderBy('name')->get(['id', 'name', 'unit']);
            $payload['routes'] = FleetRoute::query()->where('status', MasterStatus::Active)->orderBy('name')->get(['id', 'name']);
        }

        return ApiResponse::success(['options' => $payload]);
    }

    private function denyDriversAndUnauthorized(Request $request): bool
    {
        return $this->masterAccess->isDriver($request->user()) || ! $this->masterAccess->canRead($request->user());
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  list<string>  $searchFields
     */
    private function indexMaster(Request $request, string $modelClass, string $key, array $searchFields): JsonResponse
    {
        if ($this->denyDriversAndUnauthorized($request)) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $query = $modelClass::query();
        if ($search = $request->string('search')->toString()) {
            $query->where(function ($q) use ($search, $searchFields): void {
                foreach ($searchFields as $i => $field) {
                    $i === 0
                        ? $q->where($field, 'like', '%'.$search.'%')
                        : $q->orWhere($field, 'like', '%'.$search.'%');
                }
            });
        }
        if ($refused = $this->applyStatusFilter($request, $query)) {
            return $refused;
        }

        $paginator = $query->orderBy($searchFields[0] ?? 'id')
            ->paginate(min(100, max(1, $request->integer('per_page', 20))));

        return ApiResponse::success([
            $key => $paginator->getCollection()->map(fn (Model $m) => $m->toArray())->all(),
        ], $this->paginationMeta($paginator));
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $rules
     */
    private function storeMaster(Request $request, string $modelClass, string $key, array $rules, string $auditAction): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $data = $request->validate($rules);
        /** @var Model $model */
        $model = $modelClass::query()->create([
            ...$data,
            'company_id' => $this->tenantContext->companyId(),
        ]);

        $this->auditLogger->log($auditAction, $request->user(), $this->tenantContext->companyId(), $model);

        return ApiResponse::success([$key => $model->toArray()], status: 201);
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $rules
     */
    private function updateMaster(Request $request, string $modelClass, int $id, string $key, array $rules, string $auditAction): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        /** @var Model $model */
        $model = $modelClass::query()->findOrFail($id);
        $data = $request->validate($rules);
        $model->fill($data)->save();
        $this->auditLogger->log($auditAction, $request->user(), $this->tenantContext->companyId(), $model);

        return ApiResponse::success([$key => $model->fresh()->toArray()]);
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function archiveMaster(Request $request, string $modelClass, int $id, string $auditAction): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        /** @var Model $model */
        $model = $modelClass::query()->findOrFail($id);
        if ($model->isFillable('status')) {
            $model->forceFill(['status' => MasterStatus::Archived])->save();
        }
        if (method_exists($model, 'delete')) {
            $model->delete();
        }
        $this->auditLogger->log($auditAction, $request->user(), $this->tenantContext->companyId(), $model);

        return ApiResponse::success(['archived' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeRoute(FleetRoute $route): array
    {
        return [
            'id' => $route->id,
            'name' => $route->name,
            'origin_location_id' => $route->origin_location_id,
            'destination_location_id' => $route->destination_location_id,
            'origin' => $route->relationLoaded('origin') ? ['id' => $route->origin?->id, 'name' => $route->origin?->name] : null,
            'destination' => $route->relationLoaded('destination') ? ['id' => $route->destination?->id, 'name' => $route->destination?->name] : null,
            'estimated_distance_km' => $route->estimated_distance_km !== null ? (string) $route->estimated_distance_km : null,
            'status' => EnumValue::toString($route->status),
            'notes' => $route->notes,
        ];
    }
}
