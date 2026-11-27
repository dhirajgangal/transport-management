<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanyBranch;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Company\StoreCompanyBranchRequest;
use App\Http\Resources\CompanyBranchResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CompanyBranchController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(): JsonResponse
    {
        Gate::authorize('view', Company::query()->findOrFail($this->tenantContext->companyId()));

        $branches = CompanyBranch::query()->orderByDesc('is_head_office')->orderBy('name')->get();

        return ApiResponse::success([
            'branches' => CompanyBranchResource::collection($branches)->resolve(),
        ]);
    }

    public function store(StoreCompanyBranchRequest $request): JsonResponse
    {
        $company = Company::query()->findOrFail($this->tenantContext->companyId());
        Gate::authorize('update', $company);

        $branch = DB::transaction(function () use ($request, $company) {
            $data = $request->validated();

            if (! empty($data['is_head_office'])) {
                CompanyBranch::query()->where('is_head_office', true)->update(['is_head_office' => false]);
            }

            $branch = CompanyBranch::query()->create([
                ...$data,
                'company_id' => $company->id,
                'code' => strtoupper($data['code']),
                'status' => $data['status'] ?? 'active',
            ]);

            $this->auditLogger->log('company.branch.created', $request->user(), $company->id, $branch);

            return $branch;
        });

        return ApiResponse::success([
            'branch' => (new CompanyBranchResource($branch))->resolve(),
        ], status: 201);
    }

    public function update(Request $request, int $branch): JsonResponse
    {
        $company = Company::query()->findOrFail($this->tenantContext->companyId());
        Gate::authorize('update', $company);

        $model = CompanyBranch::query()->findOrFail($branch);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'code' => [
                'sometimes',
                'string',
                'max:64',
                'alpha_dash',
                Rule::unique('company_branches', 'code')
                    ->where(fn ($q) => $q->where('company_id', $company->id))
                    ->ignore($model->id),
            ],
            'city' => ['sometimes', 'nullable', 'string', 'max:120'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'contact_mobile' => ['sometimes', 'nullable', 'string', 'max:20'],
            'is_head_office' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $model = DB::transaction(function () use ($data, $model, $request, $company) {
            if (! empty($data['is_head_office'])) {
                CompanyBranch::query()
                    ->where('id', '!=', $model->id)
                    ->where('is_head_office', true)
                    ->update(['is_head_office' => false]);
            }

            if (isset($data['code'])) {
                $data['code'] = strtoupper($data['code']);
            }

            $model->fill($data)->save();

            $this->auditLogger->log('company.branch.updated', $request->user(), $company->id, $model);

            return $model->fresh();
        });

        return ApiResponse::success([
            'branch' => (new CompanyBranchResource($model))->resolve(),
        ]);
    }

    public function destroy(Request $request, int $branch): JsonResponse
    {
        $company = Company::query()->findOrFail($this->tenantContext->companyId());
        Gate::authorize('update', $company);

        $model = CompanyBranch::query()->findOrFail($branch);
        $model->delete();

        $this->auditLogger->log('company.branch.archived', $request->user(), $company->id, $model);

        return ApiResponse::success(['archived' => true]);
    }
}
