<?php

namespace Tests\Feature\Masters;

use App\Domain\Fleet\Enums\PartnershipStatus;
use App\Domain\Fleet\Models\Partner;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class VehicleGroupAndPartnershipTest extends TestCase
{
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_ownership_and_profit_configured_independently(): void
    {
        $tenant = $this->createTenantWithRoles('VP');
        app(TenantContext::class)->set($tenant['company']->id);
        $cid = (string) $tenant['company']->id;

        $vehicle = Vehicle::factory()->create(['company_id' => $tenant['company']->id]);
        $p1 = Partner::factory()->create(['company_id' => $tenant['company']->id, 'partner_type' => 'individual']);
        $p2 = Partner::factory()->create(['company_id' => $tenant['company']->id, 'partner_type' => 'organization']);
        $p3 = Partner::factory()->create(['company_id' => $tenant['company']->id, 'partner_type' => 'joint']);

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', $cid)
            ->postJson('/api/v1/vehicles/'.$vehicle->id.'/partnerships', [
                'effective_from' => '2025-01-01',
                'status' => PartnershipStatus::Active->value,
                'shares' => [
                    ['partner_id' => $p1->id, 'share_percent' => '50.00', 'share_type' => 'ownership'],
                    ['partner_id' => $p2->id, 'share_percent' => '25.00', 'share_type' => 'ownership'],
                    ['partner_id' => $p3->id, 'share_percent' => '25.00', 'share_type' => 'ownership'],
                ],
            ])
            ->assertCreated()
            ->assertJsonCount(3, 'data.vehicle_partners');

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', $cid)
            ->postJson('/api/v1/vehicles/'.$vehicle->id.'/partnerships', [
                'effective_from' => '2025-01-01',
                'status' => PartnershipStatus::Active->value,
                'shares' => [
                    ['partner_id' => $p1->id, 'share_percent' => '40.00', 'share_type' => 'profit'],
                    ['partner_id' => $p2->id, 'share_percent' => '30.00', 'share_type' => 'profit'],
                    ['partner_id' => $p3->id, 'share_percent' => '30.00', 'share_type' => 'profit'],
                ],
            ])
            ->assertCreated()
            ->assertJsonCount(3, 'data.vehicle_partners');

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', $cid)
            ->postJson('/api/v1/vehicles/'.$vehicle->id.'/partnerships', [
                'effective_from' => '2025-06-01',
                'status' => PartnershipStatus::Active->value,
                'shares' => [
                    ['partner_id' => $p1->id, 'share_percent' => '50.00', 'share_type' => 'ownership'],
                    ['partner_id' => $p2->id, 'share_percent' => '50.00', 'share_type' => 'profit'],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'partnership_invalid');
    }

    public function test_vehicle_groups_and_identity_maps_are_tenant_scoped(): void
    {
        $a = $this->createTenantWithRoles('GA');
        $b = $this->createTenantWithRoles('GB');
        app(TenantContext::class)->set($a['company']->id);

        $vehicle = Vehicle::factory()->create(['company_id' => $a['company']->id]);

        $this->actingAsMobile($a['owner'], $a['company'], TenantRole::Owner);
        $groupId = $this->withHeader('X-Company-Id', (string) $a['company']->id)
            ->postJson('/api/v1/vehicle-groups', [
                'name' => 'Anjani Group',
                'code' => 'ANJ',
            ])
            ->assertCreated()
            ->json('data.vehicle_group.id');

        $this->actingAsMobile($a['owner'], $a['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', (string) $a['company']->id)
            ->postJson("/api/v1/vehicle-groups/{$groupId}/members", [
                'vehicle_id' => $vehicle->id,
                'effective_from' => '2025-01-01',
            ])
            ->assertCreated();

        $this->actingAsMobile($a['owner'], $a['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', (string) $a['company']->id)
            ->postJson('/api/v1/entity-identity-maps', [
                'entity_type' => 'vehicle',
                'external_key' => 'GJ-14-Z-4680',
                'notes' => 'Distinct from AT-4680',
            ])
            ->assertCreated()
            ->assertJsonPath('data.identity_map.do_not_merge', true)
            ->assertJsonPath('data.identity_map.status', 'do_not_merge');

        $this->actingAsMobile($b['owner'], $b['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', (string) $b['company']->id)
            ->getJson("/api/v1/vehicle-groups/{$groupId}")
            ->assertNotFound();
    }
}
