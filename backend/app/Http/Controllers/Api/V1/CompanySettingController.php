<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\CompanySetting;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tenant-scoped settings used for Phase 1 isolation tests and owner configuration.
 */
class CompanySettingController extends Controller
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function index(): JsonResponse
    {
        $settings = CompanySetting::query()->orderBy('key')->get()->map(fn (CompanySetting $setting) => [
            'key' => $setting->key,
            'value' => $setting->value,
        ]);

        return ApiResponse::success([
            'settings' => $settings,
            'company_id' => $this->tenantContext->companyId(),
        ]);
    }

    public function upsert(Request $request): JsonResponse
    {
        if (app(TenantContext::class)->role() !== TenantRole::Owner->value) {
            return ApiResponse::error('forbidden', 'Only a company owner may change company settings.', 403);
        }

        $data = $request->validate([
            'key' => ['required', 'string', 'max:100'],
            'value' => ['nullable', 'array'],
        ]);

        $setting = CompanySetting::query()->updateOrCreate(
            [
                'company_id' => $this->tenantContext->companyId(),
                'key' => $data['key'],
            ],
            ['value' => $data['value'] ?? null],
        );

        return ApiResponse::success([
            'setting' => [
                'key' => $setting->key,
                'value' => $setting->value,
            ],
        ]);
    }

    public function show(string $key): JsonResponse
    {
        $setting = CompanySetting::query()->where('key', $key)->first();

        if ($setting === null) {
            return ApiResponse::error('not_found', 'Setting not found.', 404);
        }

        return ApiResponse::success([
            'setting' => [
                'key' => $setting->key,
                'value' => $setting->value,
            ],
        ]);
    }
}
