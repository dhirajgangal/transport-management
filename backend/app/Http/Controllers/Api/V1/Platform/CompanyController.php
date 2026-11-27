<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Models\CompanySetting;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\CompanyLifecycleService;
use App\Http\Controllers\Controller;
use App\Http\Resources\CompanyResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;

class CompanyController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly CompanyLifecycleService $lifecycle,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $companies = Company::query()
            ->orderByDesc('id')
            ->paginate(min((int) $request->integer('per_page', 20), 100));

        return ApiResponse::success([
            'companies' => CompanyResource::collection($companies->items())->resolve(),
        ], [
            'page' => $companies->currentPage(),
            'per_page' => $companies->perPage(),
            'total' => $companies->total(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:160'],
            'company_code' => ['required', 'string', 'max:64', 'alpha_dash', 'unique:companies,code'],
            'status' => ['sometimes', Rule::in(CompanyStatus::values())],
            'timezone' => ['sometimes', 'timezone'],
            'owner_name' => ['required', 'string', 'max:120'],
            'owner_email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'owner_mobile' => ['required', 'string', 'max:20', 'unique:users,mobile'],
            'password' => ['required', Password::defaults()],
        ]);

        $company = DB::transaction(function () use ($data, $request) {
            $owner = User::query()->create([
                'name' => $data['owner_name'],
                'email' => $data['owner_email'],
                'mobile' => $data['owner_mobile'],
                'password' => $data['password'],
                'status' => 'active',
            ]);

            $company = Company::query()->create([
                'name' => $data['company_name'],
                'code' => strtoupper($data['company_code']),
                'status' => CompanyStatus::from($data['status'] ?? CompanyStatus::Trial->value),
                'timezone' => $data['timezone'] ?? config('transport.company_default_timezone'),
                'currency' => config('transport.company_default_currency'),
                'contact_name' => $owner->name,
                'contact_email' => $owner->email,
                'contact_mobile' => $owner->mobile,
            ]);

            CompanySetting::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'key' => 'onboarding',
                'value' => ['source' => 'platform_admin', 'completed' => false],
            ]);

            CompanyMembership::query()->create([
                'company_id' => $company->id,
                'user_id' => $owner->id,
                'role' => TenantRole::Owner,
                'status' => MembershipStatus::Active,
                'accepted_at' => now(),
            ]);

            $this->auditLogger->log('platform.company.created', $request->user(), $company->id, $company);

            return $company;
        });

        return ApiResponse::success([
            'company' => (new CompanyResource($company))->resolve(),
        ], status: 201);
    }

    public function show(Company $company): JsonResponse
    {
        return ApiResponse::success([
            'company' => (new CompanyResource($company))->resolve(),
        ]);
    }

    public function activate(Request $request, Company $company): JsonResponse
    {
        $company = $this->lifecycle->activate($company, $request->user());

        return ApiResponse::success([
            'company' => (new CompanyResource($company))->resolve(),
        ]);
    }

    public function suspend(Request $request, Company $company): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $company = $this->lifecycle->suspend(
            $company,
            $request->user(),
            $data['reason'] ?? null,
        );

        return ApiResponse::success([
            'company' => (new CompanyResource($company))->resolve(),
        ]);
    }

    public function reactivate(Request $request, Company $company): JsonResponse
    {
        try {
            $company = $this->lifecycle->reactivate($company, $request->user());
        } catch (InvalidArgumentException $exception) {
            return ApiResponse::error('invalid_state', $exception->getMessage(), 422);
        }

        return ApiResponse::success([
            'company' => (new CompanyResource($company))->resolve(),
        ]);
    }
}
