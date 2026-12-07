<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\SaaS\Enums\BillingInterval;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\SaaS\Services\PlatformAnalyticsService;
use App\Domain\SaaS\Services\SubscriptionLifecycleService;
use App\Domain\SaaS\Support\SubscriptionAccessType;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Models\CompanySetting;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\CompanyLifecycleService;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Resources\CompanyResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CompanyController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly CompanyLifecycleService $lifecycle,
        private readonly SubscriptionLifecycleService $subscriptions,
        private readonly PlatformAnalyticsService $analytics,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:160'],
            'status' => ['sometimes', 'nullable', Rule::in(CompanyStatus::values())],
            'access' => ['sometimes', 'nullable', Rule::in(SubscriptionAccessType::FILTERS)],
        ]);
        $query = Company::query()->orderByDesc('id');
        if (! empty($filters['access'])) {
            $this->analytics->whereAccess($query, $filters['access']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $term = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($inner) use ($term): void {
                $inner->where('name', 'like', $term)
                    ->orWhere('code', 'like', $term)
                    ->orWhere('legal_name', 'like', $term)
                    ->orWhere('contact_email', 'like', $term)
                    ->orWhere('contact_mobile', 'like', $term);
            });
        }
        $companies = $query->paginate(min((int) $request->integer('per_page', 20), 100));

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
            'legal_name' => ['nullable', 'string', 'max:160'],
            'locale' => ['nullable', Rule::in(['en', 'hi', 'gu'])],
            'plan_id' => ['nullable', 'integer'],
            'billing_interval' => ['nullable', Rule::in(['monthly', 'yearly'])],
            'start_mode' => ['nullable', Rule::in(['trial', 'paid'])],
            'owner_name' => ['required', 'string', 'max:120'],
            'owner_email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'owner_mobile' => ['required', 'string', 'max:20', 'unique:users,mobile'],
            'password' => ['required', Password::defaults()],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_mobile' => ['nullable', 'string', 'max:20'],
        ]);
        if (($data['start_mode'] ?? null) !== null && empty($data['plan_id'])) {
            throw ValidationException::withMessages(['plan_id' => ['Choose a plan.']]);
        }
        if (($data['start_mode'] ?? null) === 'paid' && empty($data['billing_interval'])) {
            throw ValidationException::withMessages(['billing_interval' => ['Choose a billing cycle.']]);
        }
        if (! empty($data['plan_id']) && empty($data['start_mode'])) {
            throw ValidationException::withMessages(['start_mode' => ['Choose trial or paid.']]);
        }

        try {
            $company = DB::transaction(function () use ($data, $request) {
                $owner = User::query()->create([
                    'name' => $data['owner_name'],
                    'email' => $data['owner_email'],
                    'mobile' => $data['owner_mobile'],
                    'password' => $data['password'],
                    'locale' => $data['locale'] ?? 'en',
                    'status' => 'active',
                    'is_platform_admin' => false,
                ]);

                $company = Company::query()->create([
                    'name' => $data['company_name'],
                    'legal_name' => $data['legal_name'] ?? null,
                    'code' => strtoupper($data['company_code']),
                    'status' => CompanyStatus::from($data['status'] ?? CompanyStatus::Trial->value),
                    'timezone' => $data['timezone'] ?? config('transport.company_default_timezone'),
                    'locale' => $data['locale'] ?? 'en',
                    'currency' => config('transport.company_default_currency'),
                    'contact_name' => $data['contact_name'] ?? $owner->name,
                    'contact_email' => $data['contact_email'] ?? $owner->email,
                    'contact_mobile' => $data['contact_mobile'] ?? $owner->mobile,
                ]);

                CompanySetting::withoutGlobalScopes()->create([
                    'company_id' => $company->id,
                    'key' => 'onboarding',
                    'value' => [
                        'source' => 'platform_admin',
                        'completed' => true,
                        'owner_user_id' => $owner->id,
                    ],
                ]);

                CompanyMembership::query()->create([
                    'company_id' => $company->id,
                    'user_id' => $owner->id,
                    'role' => TenantRole::Owner,
                    'status' => MembershipStatus::Active,
                    'invited_by' => $request->user()->id,
                    'invited_at' => now(),
                    'accepted_at' => now(),
                ]);

                $this->auditLogger->log('platform.company.created', $request->user(), $company->id, $company);

                if (! empty($data['plan_id'])) {
                    $context = app(TenantContext::class);
                    $context->set($company->id, null, TenantRole::Owner->value);
                    try {
                        if ($data['start_mode'] === 'trial') {
                            $this->subscriptions->startTrial($company->id, (int) $data['plan_id'], $request->user());
                        } else {
                            $this->subscriptions->beginCheckout(
                                $company->id,
                                (int) $data['plan_id'],
                                BillingInterval::from($data['billing_interval']),
                                $request->user(),
                            );
                        }
                    } finally {
                        $context->clear();
                    }
                }

                return $company;
            });
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return ApiResponse::success([
            'company' => (new CompanyResource($company))->resolve(),
        ], status: 201);
    }

    public function update(Request $request, Company $company): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'legal_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'locale' => ['sometimes', Rule::in(['en', 'hi', 'gu'])],
            'timezone' => ['sometimes', 'timezone'],
            'city' => ['sometimes', 'nullable', 'string', 'max:120'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'contact_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'contact_email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'contact_mobile' => ['sometimes', 'nullable', 'string', 'max:20'],
        ]);
        $company->fill($data);
        $company->save();
        $this->auditLogger->log('platform.company.updated', $request->user(), $company->id, $company);

        return ApiResponse::success([
            'company' => (new CompanyResource($company->fresh()))->resolve(),
        ]);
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
