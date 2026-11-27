<?php

namespace Database\Seeders;

use App\Domain\Fleet\Services\ExpenseCategorySeederService;
use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\PlatformRole;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Models\CompanySetting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Local/testing demo accounts only. Never enable in production.
 */
class LocalDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('LocalDemoSeeder may only run in local or testing environments.');
        }

        $password = (string) config('transport.demo_seed_password');

        $platform = User::query()->updateOrCreate(
            ['email' => 'platform@transportpro.local'],
            [
                'name' => 'Platform Super Admin',
                'mobile' => '9000000001',
                'password' => Hash::make($password),
                'status' => 'active',
                'is_platform_admin' => true,
                'platform_role' => PlatformRole::SuperAdmin,
                'locale' => 'en',
            ],
        );

        $companyA = $this->seedCompany(
            code: 'SHREE_A',
            name: 'Shree Transport',
            password: $password,
            ownerMobile: '9000000011',
            staffMobile: '9000000012',
            driverMobile: '9000000013',
        );

        $companyB = $this->seedCompany(
            code: 'MARUTI_B',
            name: 'Maruti Logistics',
            password: $password,
            ownerMobile: '9000000021',
            staffMobile: '9000000022',
            driverMobile: '9000000023',
        );

        // Multi-company user for membership switching tests.
        $shared = User::query()->updateOrCreate(
            ['email' => 'shared.owner@transportpro.local'],
            [
                'name' => 'Shared Owner',
                'mobile' => '9000000099',
                'password' => Hash::make($password),
                'status' => 'active',
                'locale' => 'gu',
            ],
        );

        foreach ([$companyA, $companyB] as $company) {
            CompanyMembership::query()->updateOrCreate(
                [
                    'company_id' => $company->id,
                    'user_id' => $shared->id,
                ],
                [
                    'role' => TenantRole::Owner,
                    'status' => MembershipStatus::Active,
                    'accepted_at' => now(),
                ],
            );
        }

        unset($platform);
    }

    private function seedCompany(
        string $code,
        string $name,
        string $password,
        string $ownerMobile,
        string $staffMobile,
        string $driverMobile,
    ): Company {
        $company = Company::query()->updateOrCreate(
            ['code' => $code],
            [
                'name' => $name,
                'status' => CompanyStatus::Active,
                'timezone' => 'Asia/Kolkata',
                'currency' => 'INR',
                'city' => 'Ahmedabad',
            ],
        );

        CompanySetting::withoutGlobalScopes()->updateOrCreate(
            ['company_id' => $company->id, 'key' => 'demo'],
            ['value' => ['label' => $name]],
        );

        app(ExpenseCategorySeederService::class)->seedDefaultsForCompany($company->id);

        $accounts = [
            ['role' => TenantRole::Owner, 'email' => strtolower($code).'.owner@transportpro.local', 'mobile' => $ownerMobile, 'name' => $name.' Owner'],
            ['role' => TenantRole::OfficeStaff, 'email' => strtolower($code).'.staff@transportpro.local', 'mobile' => $staffMobile, 'name' => $name.' Staff'],
            ['role' => TenantRole::Driver, 'email' => strtolower($code).'.driver@transportpro.local', 'mobile' => $driverMobile, 'name' => $name.' Driver'],
        ];

        foreach ($accounts as $account) {
            $user = User::query()->updateOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'mobile' => $account['mobile'],
                    'password' => Hash::make($password),
                    'status' => 'active',
                    'locale' => 'en',
                ],
            );

            CompanyMembership::query()->updateOrCreate(
                [
                    'company_id' => $company->id,
                    'user_id' => $user->id,
                ],
                [
                    'role' => $account['role'],
                    'status' => MembershipStatus::Active,
                    'accepted_at' => now(),
                ],
            );
        }

        return $company;
    }
}
