<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SuperAdminPlanContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_plan_catalog_versions_and_planned_feature_rejection_match_the_contract(): void
    {
        $admin = User::factory()->platformAdmin()->create([
            'email' => 'plans@transportpro.test',
            'password' => Hash::make('password'),
        ]);

        $this->postJson('/api/v1/auth/platform/login', [
            'login' => 'plans@transportpro.test',
            'password' => 'password',
        ])->assertOk();
        $this->passPlatformMfa($admin);

        $features = $this->getJson('/api/v1/platform/saas/features')
            ->assertOk()
            ->json('data.features');
        $this->assertIsArray($features);
        $autoSync = collect($features)->firstWhere('code', 'fastag.auto_sync');
        $synthetic = collect($features)->firstWhere('code', 'fastag.sync.synthetic');
        $this->assertSame('planned', $autoSync['availability']);
        $this->assertFalse($autoSync['operational']);
        $this->assertSame('available', $synthetic['availability']);
        $this->assertArrayHasKey('description', $autoSync);

        $created = $this->postJson('/api/v1/platform/saas/plans', [
            'code' => 'phase8a',
            'name' => 'Phase 8A contract',
            'version' => [
                'price_monthly' => '499.50',
                'price_yearly' => '4990.00',
                'trial_enabled' => true,
                'trial_days' => 10,
                'limit_vehicles' => 3,
                'feature_codes' => ['vehicles.manage'],
            ],
        ])->assertCreated();

        $created->assertJsonPath('data.plan.code', 'PHASE8A');
        $created->assertJsonPath('data.plan.status', 'active');
        $created->assertJsonPath('data.plan.current_version.price_monthly', '499.50');
        $created->assertJsonPath('data.plan.current_version.currency', 'INR');
        $created->assertJsonPath('data.plan.current_version.limit_drivers', null);
        $this->assertIsString($created->json('data.plan.current_version.price_monthly'));
        $this->assertCount(1, $created->json('data.plan.versions'));

        $planId = $created->json('data.plan.id');
        $firstId = $created->json('data.plan.current_version.id');

        $this->postJson('/api/v1/platform/saas/plans/'.$planId.'/versions', [
            'price_monthly' => '610.00',
            'price_yearly' => '6100.00',
            'feature_codes' => ['vehicles.manage', 'drivers.manage'],
        ])->assertCreated()
            ->assertJsonPath('data.plan_version.version_number', 2)
            ->assertJsonPath('data.plan_version.is_current', true)
            ->assertJsonPath('data.plan_version.trial_enabled', true)
            ->assertJsonPath('data.plan_version.trial_days', 10)
            ->assertJsonPath('data.plan_version.limit_vehicles', 3);

        $this->postJson('/api/v1/platform/saas/plans/'.$planId.'/versions', [
            'price_monthly' => '12.999',
        ])->assertStatus(422);

        $listed = $this->getJson('/api/v1/platform/saas/plans')->assertOk();
        $plan = collect($listed->json('data.plans'))->firstWhere('id', $planId);
        $this->assertCount(2, $plan['versions']);
        $old = collect($plan['versions'])->firstWhere('id', $firstId);
        $this->assertFalse($old['is_current']);
        $this->assertSame('499.50', $old['price_monthly']);
        $this->assertNotNull($old['effective_to']);
        $this->assertSame('610.00', $plan['current_version']['price_monthly']);

        $this->postJson('/api/v1/platform/saas/plans', [
            'code' => 'phase8a',
            'name' => 'Duplicate',
        ])->assertStatus(422)->assertJsonPath('errors.code.0', 'The code has already been taken.');

        $this->postJson('/api/v1/platform/saas/plans/'.$planId.'/versions', [
            'price_monthly' => '1.00',
            'feature_codes' => ['fastag.auto_sync'],
        ])->assertStatus(422)->assertJsonPath('error.code', 'saas_feature_not_operational');

        $this->patchJson('/api/v1/platform/saas/plans/'.$planId, [
            'status' => 'archived',
            'name' => 'Phase 8A archived',
        ])->assertOk()
            ->assertJsonPath('data.plan.status', 'archived')
            ->assertJsonPath('data.plan.current_version.price_monthly', '610.00');
    }
}
