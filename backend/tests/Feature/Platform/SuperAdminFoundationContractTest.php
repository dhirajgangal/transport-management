<?php

namespace Tests\Feature\Platform;

use App\Domain\Tenancy\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SuperAdminFoundationContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_session_company_list_and_health_match_super_admin_contract(): void
    {
        $admin = User::factory()->platformAdmin()->create([
            'email' => 'foundation@transportpro.test',
            'password' => Hash::make('password'),
            'locale' => 'en',
            'preferred_theme' => 'system',
        ]);

        Company::factory()->create([
            'name' => 'Foundation Transport',
            'code' => 'FOUND001',
            'currency' => 'INR',
        ]);

        $this->postJson('/api/v1/auth/platform/login', [
            'login' => 'foundation@transportpro.test',
            'password' => 'password',
        ])->assertOk()
            ->assertJsonStructure([
                'success',
                'data' => [
                    'mfa_required',
                    'user' => [
                        'id', 'name', 'email', 'mobile', 'locale', 'preferred_theme',
                        'status', 'is_platform_admin', 'platform_role', 'mfa_enabled', 'last_login_at',
                    ],
                ],
            ])
            ->assertJsonPath('data.user.is_platform_admin', true)
            ->assertJsonPath('data.user.id', $admin->id);
        $this->passPlatformMfa($admin);

        $this->getJson('/api/v1/auth/platform/session')
            ->assertOk()
            ->assertJsonStructure(['data' => ['user' => ['id'], 'mfa_satisfied']]);

        $list = $this->getJson('/api/v1/platform/companies?per_page=20&page=1')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'companies' => [[
                        'id', 'uuid', 'name', 'code', 'status', 'timezone', 'currency',
                        'contact_name', 'contact_mobile', 'contact_email', 'city', 'address',
                        'has_logo', 'suspended_at', 'suspended_reason',
                    ]],
                ],
                'meta' => ['page', 'per_page', 'total'],
            ])
            ->assertJsonPath('data.companies.0.code', 'FOUND001');

        $companyId = $list->json('data.companies.0.id');

        $this->getJson('/api/v1/platform/companies/'.$companyId)
            ->assertOk()
            ->assertJsonPath('data.company.currency', 'INR');

        $this->patchJson('/api/v1/me/preferences', ['locale' => 'gu', 'preferred_theme' => 'dark'])
            ->assertOk()
            ->assertJsonPath('data.user.locale', 'gu')
            ->assertJsonPath('data.user.preferred_theme', 'dark');

        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['service', 'version', 'environment', 'status', 'database' => ['connected'], 'timestamp'],
            ]);
    }
}
