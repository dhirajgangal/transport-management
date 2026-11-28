<?php

namespace Tests\Feature\Tenancy;

use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class CompanyLifecycleTest extends TestCase
{
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_suspended_user_cannot_use_existing_token(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('Password1!'),
        ]);

        $login = $this->postJson('/api/v1/auth/mobile/login', [
            'login' => $user->email,
            'password' => 'Password1!',
            'device_uuid' => 'suspend-user',
        ])->assertOk();

        $token = $login->json('data.token');

        $user->forceFill(['status' => 'suspended'])->save();

        $this->withToken($token)
            ->getJson('/api/v1/me')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'account_inactive');

        $this->withToken($token)
            ->getJson('/api/v1/me')
            ->assertUnauthorized();
    }

    public function test_platform_suspend_revokes_member_tokens_and_blocks_tenant_access(): void
    {
        $tenant = $this->createTenantWithRoles('SUS');

        $login = $this->postJson('/api/v1/auth/mobile/login', [
            'login' => $tenant['owner']->email,
            'password' => 'password',
            'device_uuid' => 'owner-device',
        ])->assertOk();

        $token = $login->json('data.token');

        $this->withToken($token)
            ->postJson('/api/v1/memberships/select', ['company_id' => $tenant['company']->id])
            ->assertOk();

        $admin = User::factory()->platformAdmin()->create([
            'password' => Hash::make('Password1!'),
        ]);

        $this->postJson('/api/v1/auth/platform/login', [
            'login' => $admin->email,
            'password' => 'Password1!',
        ])->assertOk();
        $this->passPlatformMfa($admin);

        $this->postJson(
            '/api/v1/platform/companies/'.$tenant['company']->id.'/suspend',
            ['reason' => 'Non-payment'],
        )->assertOk()
            ->assertJsonPath('data.company.status', CompanyStatus::Suspended->value);

        $this->assertSame(CompanyStatus::Suspended, $tenant['company']->fresh()->status);
        $this->assertSame(0, $tenant['owner']->tokens()->count());

        // Token rows were deleted; Sanctum still authenticates the in-memory test token
        // until the next login, but tenant context must fail closed for the suspended company.
        $this->withToken($token)
            ->getJson('/api/v1/company/settings')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'tenant_context_required');

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $tenant['owner']->id,
            'tokenable_type' => User::class,
        ]);
    }

    public function test_owner_can_update_company_profile_and_manage_branches(): void
    {
        $tenant = $this->createTenantWithRoles('PRF');

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->patchJson('/api/v1/company', [
            'name' => 'Updated Fleet',
            'city' => 'Rajkot',
        ])->assertOk()
            ->assertJsonPath('data.company.name', 'Updated Fleet')
            ->assertJsonPath('data.company.city', 'Rajkot');

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $create = $this->postJson('/api/v1/company/branches', [
            'name' => 'Head Office',
            'code' => 'hq',
            'city' => 'Rajkot',
            'is_head_office' => true,
        ])->assertCreated()
            ->assertJsonPath('data.branch.code', 'HQ');

        $branchId = $create->json('data.branch.id');

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->getJson('/api/v1/company/branches')
            ->assertOk()
            ->assertJsonCount(1, 'data.branches');

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->patchJson('/api/v1/company/branches/'.$branchId, [
            'name' => 'Main Yard',
        ])->assertOk()
            ->assertJsonPath('data.branch.name', 'Main Yard');

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->deleteJson('/api/v1/company/branches/'.$branchId)
            ->assertOk()
            ->assertJsonPath('data.archived', true);

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->getJson('/api/v1/company/branches')
            ->assertOk()
            ->assertJsonCount(0, 'data.branches');
    }

    public function test_driver_cannot_update_company_profile(): void
    {
        $tenant = $this->createTenantWithRoles('DRV');
        $this->actingAsMobile($tenant['driver'], $tenant['company'], TenantRole::Driver);

        $this->patchJson('/api/v1/company', [
            'name' => 'Hacked',
        ])->assertForbidden();
    }

    public function test_platform_can_reactivate_suspended_company(): void
    {
        $tenant = $this->createTenantWithRoles('REA');
        $admin = User::factory()->platformAdmin()->create([
            'password' => Hash::make('Password1!'),
        ]);

        $tenant['company']->forceFill([
            'status' => CompanyStatus::Suspended,
            'suspended_at' => now(),
            'suspended_reason' => 'test',
        ])->save();

        $this->postJson('/api/v1/auth/platform/login', [
            'login' => $admin->email,
            'password' => 'Password1!',
        ])->assertOk();
        $this->passPlatformMfa($admin);

        $this->postJson('/api/v1/platform/companies/'.$tenant['company']->id.'/reactivate')
            ->assertOk()
            ->assertJsonPath('data.company.status', CompanyStatus::Active->value);

        $this->assertNull($tenant['company']->fresh()->suspended_at);
    }
}
