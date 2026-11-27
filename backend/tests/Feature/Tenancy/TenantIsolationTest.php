<?php

namespace Tests\Feature\Tenancy;

use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\CompanySetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_company_settings_are_isolated_across_tenants(): void
    {
        $a = $this->createTenantWithRoles('AAA');
        $b = $this->createTenantWithRoles('BBB');

        $this->actingAsMobile($a['owner'], $a['company'], TenantRole::Owner);

        $this->withHeader('X-Company-Id', (string) $a['company']->id)
            ->getJson('/api/v1/company/settings')
            ->assertOk()
            ->assertJsonPath('data.company_id', $a['company']->id)
            ->assertJsonFragment(['key' => 'demo']);

        // Owner of A must not read B by spoofing company header.
        $this->actingAsMobile($a['owner'], $a['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', (string) $b['company']->id)
            ->getJson('/api/v1/company/settings')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'tenant_context_required');

        $this->actingAsMobile($b['owner'], $b['company'], TenantRole::Owner);

        $response = $this->withHeader('X-Company-Id', (string) $b['company']->id)
            ->getJson('/api/v1/company/settings')
            ->assertOk();

        $keys = collect($response->json('data.settings'))->pluck('value.secret');
        $this->assertTrue($keys->contains($b['company']->code));
        $this->assertFalse($keys->contains($a['company']->code));
    }

    public function test_nested_setting_lookup_does_not_leak_other_company_keys(): void
    {
        $a = $this->createTenantWithRoles('LEA');
        $b = $this->createTenantWithRoles('LEB');

        CompanySetting::withoutGlobalScopes()->create([
            'company_id' => $b['company']->id,
            'key' => 'private_b',
            'value' => ['hidden' => true],
        ]);

        $this->actingAsMobile($a['owner'], $a['company'], TenantRole::Owner);

        $this->withHeader('X-Company-Id', (string) $a['company']->id)
            ->getJson('/api/v1/company/settings/private_b')
            ->assertNotFound();
    }

    public function test_membership_select_switches_active_company_for_shared_user(): void
    {
        $a = $this->createTenantWithRoles('SWA');
        $b = $this->createTenantWithRoles('SWB');

        // Attach owner A also to company B.
        $a['owner']->memberships()->create([
            'company_id' => $b['company']->id,
            'role' => TenantRole::Owner,
            'status' => 'active',
            'accepted_at' => now(),
        ]);

        $login = $this->postJson('/api/v1/auth/mobile/login', [
            'login' => $a['owner']->email,
            'password' => 'password',
            'device_uuid' => 'switch-device',
        ])->assertOk();

        $token = $login->json('data.token');

        $this->withToken($token)
            ->postJson('/api/v1/memberships/select', ['company_id' => $a['company']->id])
            ->assertOk();

        $this->withToken($token)
            ->getJson('/api/v1/company/settings')
            ->assertOk()
            ->assertJsonPath('data.company_id', $a['company']->id);

        $this->withToken($token)
            ->postJson('/api/v1/memberships/select', ['company_id' => $b['company']->id])
            ->assertOk();

        $this->withToken($token)
            ->getJson('/api/v1/company/settings')
            ->assertOk()
            ->assertJsonPath('data.company_id', $b['company']->id);
    }

    public function test_requests_without_tenant_context_fail_closed(): void
    {
        $a = $this->createTenantWithRoles('NIL');

        $this->actingAsMobile($a['owner']);

        $this->getJson('/api/v1/company/settings')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'tenant_context_required');
    }
}
