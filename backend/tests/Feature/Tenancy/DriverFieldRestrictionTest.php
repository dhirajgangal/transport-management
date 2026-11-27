<?php

namespace Tests\Feature\Tenancy;

use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\FieldVisibility;
use App\Domain\Tenancy\Services\RolePermissionRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class DriverFieldRestrictionTest extends TestCase
{
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_driver_payload_strips_commercial_fields(): void
    {
        $payload = [
            'id' => 10,
            'route' => 'Ahmedabad-Surat',
            'freight_amount' => '101500.00',
            'profit' => '9959.00',
            'party_balance' => '5000.00',
            'status' => 'in_transit',
        ];

        $filtered = FieldVisibility::filter($payload, TenantRole::Driver->value);

        $this->assertSame('Ahmedabad-Surat', $filtered['route']);
        $this->assertArrayNotHasKey('freight_amount', $filtered);
        $this->assertArrayNotHasKey('profit', $filtered);
        $this->assertArrayNotHasKey('party_balance', $filtered);
    }

    public function test_owner_payload_keeps_commercial_fields(): void
    {
        $payload = [
            'freight_amount' => '101500.00',
            'profit' => '9959.00',
        ];

        $filtered = FieldVisibility::filter($payload, TenantRole::Owner->value);

        $this->assertSame($payload, $filtered);
    }

    public function test_driver_role_lacks_commercial_permissions(): void
    {
        $this->assertFalse(RolePermissionRegistry::roleCan(TenantRole::Driver, 'trips.commercial.read'));
        $this->assertFalse(RolePermissionRegistry::roleCan(TenantRole::Driver, 'reports.profit.read'));
        $this->assertFalse(RolePermissionRegistry::roleCan(TenantRole::Driver, 'partners.distribute'));
        $this->assertTrue(RolePermissionRegistry::roleCan(TenantRole::Owner, 'trips.commercial.read'));
    }

    public function test_driver_cannot_invite_team_members(): void
    {
        $tenant = $this->createTenantWithRoles('DRV');

        $this->actingAsMobile($tenant['driver'], $tenant['company'], TenantRole::Driver);

        $this->withHeader('X-Company-Id', (string) $tenant['company']->id)
            ->postJson('/api/v1/memberships/invite', [
                'name' => 'New Driver',
                'mobile' => '9888777666',
                'role' => 'driver',
                'password' => 'Password1!',
            ])
            ->assertForbidden();
    }
}
