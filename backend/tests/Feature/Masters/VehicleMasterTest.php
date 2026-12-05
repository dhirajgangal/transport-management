<?php

namespace Tests\Feature\Masters;

use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class VehicleMasterTest extends TestCase
{
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_owner_can_create_and_list_vehicles(): void
    {
        $tenant = $this->createTenantWithRoles('VH');

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', (string) $tenant['company']->id)
            ->postJson('/api/v1/vehicles', [
                'registration_number' => 'GJ-14-AT-9510',
                'ownership_type' => 'owned',
                'brand' => 'Tata',
                'model' => '407',
                'opening_odometer' => '1000.0',
            ])
            ->assertCreated()
            ->assertJsonPath('data.vehicle.registration_number', 'GJ-14-AT-9510')
            ->assertJsonPath('data.vehicle.current_odometer', '1000.0');

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', (string) $tenant['company']->id)
            ->getJson('/api/v1/vehicles?search=9510')
            ->assertOk()
            ->assertJsonPath('data.vehicles.0.registration_number', 'GJ-14-AT-9510');
    }

    public function test_vehicle_can_be_created_with_a_driver_already_assigned(): void
    {
        $tenant = $this->createTenantWithRoles('VN');
        app(TenantContext::class)->set($tenant['company']->id);
        $driver = Driver::factory()->create(['company_id' => $tenant['company']->id]);

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', (string) $tenant['company']->id)
            ->postJson('/api/v1/vehicles', [
                'registration_number' => 'GJ01ZZ0001',
                'ownership_type' => 'owned',
                'assign_driver_id' => $driver->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.vehicle.assigned_driver.id', $driver->id);
    }

    public function test_duplicate_registration_rejected_within_company(): void
    {
        $tenant = $this->createTenantWithRoles('VD');
        app(TenantContext::class)->set($tenant['company']->id, null, TenantRole::Owner->value);

        Vehicle::factory()->create([
            'company_id' => $tenant['company']->id,
            'registration_number' => 'GJ01AB1234',
        ]);

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', (string) $tenant['company']->id)
            ->postJson('/api/v1/vehicles', [
                'registration_number' => 'GJ-01-AB-1234',
                'ownership_type' => 'owned',
            ])
            ->assertStatus(422);
    }

    public function test_cross_company_vehicle_isolated(): void
    {
        $a = $this->createTenantWithRoles('VA');
        $b = $this->createTenantWithRoles('VB');

        app(TenantContext::class)->set($a['company']->id);
        $vehicle = Vehicle::factory()->create(['company_id' => $a['company']->id]);

        $this->actingAsMobile($b['owner'], $b['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', (string) $b['company']->id)
            ->getJson('/api/v1/vehicles/'.$vehicle->id)
            ->assertNotFound();
    }

    public function test_driver_only_sees_assigned_vehicle(): void
    {
        $tenant = $this->createTenantWithRoles('VA2');
        app(TenantContext::class)->set($tenant['company']->id);

        $assigned = Vehicle::factory()->create(['company_id' => $tenant['company']->id]);
        Vehicle::factory()->create(['company_id' => $tenant['company']->id]);

        $driver = Driver::factory()->create([
            'company_id' => $tenant['company']->id,
            'user_id' => $tenant['driver']->id,
            'mobile' => $tenant['driver']->mobile,
        ]);

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', (string) $tenant['company']->id)
            ->postJson('/api/v1/vehicles/'.$assigned->id.'/assign-driver', [
                'driver_id' => $driver->id,
            ])
            ->assertCreated();

        $this->actingAsMobile($tenant['driver'], $tenant['company'], TenantRole::Driver);
        $list = $this->withHeader('X-Company-Id', (string) $tenant['company']->id)
            ->getJson('/api/v1/vehicles')
            ->assertOk()
            ->json('data.vehicles');

        $this->assertCount(1, $list);
        $this->assertSame($assigned->id, $list[0]['id']);
    }

    public function test_odometer_manual_overwrite_requires_correction_flag(): void
    {
        $tenant = $this->createTenantWithRoles('VO');
        app(TenantContext::class)->set($tenant['company']->id);
        $vehicle = Vehicle::factory()->create([
            'company_id' => $tenant['company']->id,
            'opening_odometer' => '100.0',
            'current_odometer' => '100.0',
        ]);

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', (string) $tenant['company']->id)
            ->patchJson('/api/v1/vehicles/'.$vehicle->id, [
                'current_odometer' => '50.0',
            ])
            ->assertOk()
            ->assertJsonPath('data.vehicle.current_odometer', '100.0');

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', (string) $tenant['company']->id)
            ->patchJson('/api/v1/vehicles/'.$vehicle->id, [
                'current_odometer' => '50.0',
                'odometer_correction' => true,
                'odometer_correction_reason' => 'Authorized meter reset',
            ])
            ->assertOk()
            ->assertJsonPath('data.vehicle.current_odometer', '50.0');
    }
}
