<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Accounting\Services\ChartOfAccountsSeeder;
use App\Domain\Fleet\Services\DriverCompensationService;
use App\Domain\Fleet\Services\ExpenseCategorySeederService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Models\CompanySetting;
use App\Domain\Tenancy\Services\AccountRecoveryService;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\PinAccessService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterCompanyRequest;
use App\Http\Resources\CompanyResource;
use App\Http\Resources\MembershipResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RegisterCompanyController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly ExpenseCategorySeederService $expenseCategorySeeder,
        private readonly DriverCompensationService $driverCompensationService,
        private readonly ChartOfAccountsSeeder $chartOfAccountsSeeder,
        private readonly PinAccessService $pins,
        private readonly AccountRecoveryService $recovery,
    ) {}

    public function __invoke(RegisterCompanyRequest $request): JsonResponse
    {
        $pin = $request->filled('pin') ? $request->string('pin')->toString() : null;
        // The owner confirms their email with a code at first sign-in, so mail must work.
        if ($pin !== null && ! $this->recovery->canDeliver()) {
            return ApiResponse::error('mail_not_configured', 'Email is not set up on the server yet. Ask your TransportPro provider.', 503);
        }

        $result = DB::transaction(function () use ($request, $pin) {
            $owner = User::query()->create([
                'name' => $request->string('owner_name')->toString(),
                'email' => $request->string('owner_email')->toString(),
                'mobile' => $request->string('owner_mobile')->toString(),
                // A PIN account gets an unusable password; nobody is ever told it.
                'password' => $pin === null ? $request->string('password')->toString() : Str::random(48),
                'locale' => $request->input('locale', 'en'),
                'status' => 'active',
            ]);

            $company = Company::query()->create([
                'name' => $request->string('company_name')->toString(),
                'code' => strtoupper($request->string('company_code')->toString()),
                'status' => CompanyStatus::Trial,
                // Nothing can be recorded until a trial or paid plan is running.
                'subscription_enforcement' => true,
                'timezone' => $request->input('timezone', config('transport.company_default_timezone', 'Asia/Kolkata')),
                'currency' => config('transport.company_default_currency', 'INR'),
                'contact_name' => $owner->name,
                'contact_email' => $owner->email,
                'contact_mobile' => $owner->mobile,
            ]);

            CompanySetting::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'key' => 'onboarding',
                'value' => ['source' => 'self_service', 'completed' => false],
            ]);

            $membership = CompanyMembership::query()->create([
                'company_id' => $company->id,
                'user_id' => $owner->id,
                'role' => TenantRole::Owner,
                'status' => MembershipStatus::Active,
                'accepted_at' => now(),
            ]);

            $this->expenseCategorySeeder->seedDefaultsForCompany($company->id);
            $this->driverCompensationService->seedCompanyDefaults($company->id, $owner);
            $this->chartOfAccountsSeeder->seedForCompany($company->id, $owner);

            $this->auditLogger->log('company.registered', $owner, $company->id, $company);
            if ($pin !== null) {
                $this->pins->setPersonal($owner, $pin, revoke: false);
            }

            return compact('owner', 'company', 'membership');
        });

        $result['membership']->load('company');

        return ApiResponse::success([
            'user' => (new UserResource($result['owner']))->resolve(),
            'company' => (new CompanyResource($result['company']))->resolve(),
            'membership' => (new MembershipResource($result['membership']))->resolve(),
        ], status: 201);
    }
}
