<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Company\UpdateCompanyProfileRequest;
use App\Http\Resources\CompanyResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompanyController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function show(): JsonResponse
    {
        $company = $this->currentCompany();

        Gate::authorize('view', $company);

        return ApiResponse::success([
            'company' => (new CompanyResource($company))->resolve(),
        ]);
    }

    public function update(UpdateCompanyProfileRequest $request): JsonResponse
    {
        $company = $this->currentCompany();

        Gate::authorize('update', $company);

        $company->fill($request->validated())->save();

        $this->auditLogger->log('company.profile.updated', $request->user(), $company->id, $company);

        return ApiResponse::success([
            'company' => (new CompanyResource($company->fresh()))->resolve(),
        ]);
    }

    public function uploadLogo(Request $request): JsonResponse
    {
        $company = $this->currentCompany();

        Gate::authorize('update', $company);

        $data = $request->validate([
            'logo' => ['required', 'file', 'image', 'max:2048', 'mimes:jpg,jpeg,png,webp'],
        ]);

        $disk = Storage::disk('local');

        if ($company->logo_path) {
            $disk->delete($company->logo_path);
        }

        $path = $data['logo']->store('companies/'.$company->id.'/logo', 'local');

        $company->forceFill(['logo_path' => $path])->save();

        $this->auditLogger->log('company.logo.uploaded', $request->user(), $company->id, $company);

        return ApiResponse::success([
            'company' => (new CompanyResource($company->fresh()))->resolve(),
        ]);
    }

    public function downloadLogo(): StreamedResponse|JsonResponse
    {
        $company = $this->currentCompany();

        Gate::authorize('view', $company);

        if (! $company->hasLogo() || ! Storage::disk('local')->exists($company->logo_path)) {
            return ApiResponse::error('not_found', 'Company logo not found.', 404);
        }

        return Storage::disk('local')->response($company->logo_path);
    }

    private function currentCompany(): Company
    {
        $companyId = $this->tenantContext->companyId();

        return Company::query()->findOrFail($companyId);
    }
}
