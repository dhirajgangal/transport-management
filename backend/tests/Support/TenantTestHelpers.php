<?php

namespace Tests\Support;

use App\Domain\Accounting\Services\ChartOfAccountsSeeder;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Models\CompanySetting;
use App\Models\User;
use Illuminate\Support\Facades\Session;
use Laravel\Sanctum\Sanctum;

trait TenantTestHelpers
{
    /**
     * @return array{company: Company, owner: User, staff: User, driver: User}
     */
    protected function createTenantWithRoles(string $codePrefix = 'CO'): array
    {
        $company = Company::factory()->create([
            'code' => strtoupper($codePrefix).'_'.uniqid(),
        ]);

        CompanySetting::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'key' => 'demo',
            'value' => ['secret' => $company->code],
        ]);

        $owner = User::factory()->create();
        $staff = User::factory()->create();
        $driver = User::factory()->create();

        foreach ([
            [$owner, TenantRole::Owner],
            [$staff, TenantRole::OfficeStaff],
            [$driver, TenantRole::Driver],
        ] as [$user, $role]) {
            CompanyMembership::factory()->create([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'role' => $role,
                'status' => MembershipStatus::Active,
            ]);
        }

        app(ChartOfAccountsSeeder::class)->seedForCompany($company->id, $owner);

        return compact('company', 'owner', 'staff', 'driver');
    }

    protected function actingAsMobile(User $user, ?Company $company = null, ?TenantRole $role = null): User
    {
        $abilities = ['access'];

        if ($company !== null) {
            $roleValue = $role instanceof TenantRole ? $role->value : 'owner';
            $abilities[] = 'company:'.$company->id;
            $abilities[] = 'role:'.$roleValue;

            // Sanctum::actingAs uses a Mockery token without readable abilities;
            // persist selection like a real membership select for feature tests.
            Session::put('active_company_id', $company->id);
            Session::put('active_role', $roleValue);
        }

        Sanctum::actingAs($user, $abilities);

        return $user;
    }
}
