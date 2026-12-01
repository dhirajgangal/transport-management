<?php

namespace Tests\Feature\Platform;

use App\Domain\SaaS\Models\SaasFeature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SaasTestHelpers;
use Tests\TestCase;

class FeatureCatalogAndSettingsTest extends TestCase
{
    use RefreshDatabase;
    use SaasTestHelpers;

    public function test_catalog_edits_keep_entitlements_and_settings_stay_locked(): void
    {
        $this->loginPlatformAdmin();

        $this->postJson('/api/v1/platform/saas/features', [
            'code' => 'not.a.feature',
            'name' => 'Nope',
            'availability' => 'available',
        ])->assertStatus(422)->assertJsonPath('error.code', 'saas_feature_unknown');

        $this->postJson('/api/v1/platform/saas/features', [
            'code' => 'vehicles.manage',
            'name' => 'Vehicles',
            'availability' => 'planned',
        ])->assertStatus(422)->assertJsonPath('error.code', 'saas_feature_not_operational');

        $this->getJson('/api/v1/platform/saas/features')->assertOk();
        $row = SaasFeature::query()->where('code', 'vehicles.manage')->firstOrFail();
        $row->meta = ['source' => 'engineering'];
        $row->save();

        $this->postJson('/api/v1/platform/saas/features', [
            'code' => 'vehicles.manage',
            'name' => 'Vehicles',
            'description' => 'Fleet vehicles for this company.',
            'module_group' => 'fleet',
            'availability' => 'available',
            'is_active' => true,
            'sort_order' => 11,
        ])->assertCreated();

        $saved = collect($this->getJson('/api/v1/platform/saas/features')->assertOk()->json('data.features'))
            ->firstWhere('code', 'vehicles.manage');
        $this->assertSame('Fleet vehicles for this company.', $saved['description']);
        $this->assertSame(11, $saved['sort_order']);
        $this->assertSame(['source' => 'engineering'], SaasFeature::query()->where('code', 'vehicles.manage')->firstOrFail()->meta);

        $this->postJson('/api/v1/platform/saas/features', [
            'code' => 'vehicles.manage',
            'name' => 'Vehicles',
            'description' => '',
            'module_group' => 'fleet',
            'availability' => 'available',
            'is_active' => true,
            'sort_order' => 11,
        ])->assertCreated();
        $this->assertNull(SaasFeature::query()->where('code', 'vehicles.manage')->firstOrFail()->description);

        $company = $this->postJson('/api/v1/platform/companies', [
            'company_name' => 'Catalog Haulage',
            'company_code' => 'CAT_HAUL',
            'owner_name' => 'Catalog Owner',
            'owner_email' => 'catalog.owner@transportpro.test',
            'owner_mobile' => '9000004411',
            'password' => 'Password1!',
        ])->assertCreated()->json('data.company');

        $plan = $this->postJson('/api/v1/platform/saas/plans', [
            'code' => 'CAT_PLAN',
            'name' => 'Catalog plan',
            'version' => [
                'price_monthly' => '100.00',
                'price_yearly' => '1000.00',
                'trial_enabled' => true,
                'trial_days' => 7,
                'feature_codes' => ['vehicles.manage'],
            ],
        ])->assertCreated()->json('data.plan');

        $this->postJson('/api/v1/platform/saas/companies/'.$company['id'].'/trial', [
            'plan_id' => $plan['id'],
        ])->assertCreated();
        $this->postJson('/api/v1/platform/saas/companies/'.$company['id'].'/enable-enforcement')->assertOk();

        $token = $this->postJson('/api/v1/auth/mobile/login', [
            'login' => 'catalog.owner@transportpro.test',
            'password' => 'Password1!',
            'device_name' => 'phpunit',
        ])->assertOk()->json('data.token');

        $this->flushSession();
        $headers = ['Authorization' => 'Bearer '.$token, 'X-Company-Id' => (string) $company['id']];
        $entitlements = $this->getJson('/api/v1/subscription/entitlements', $headers)->assertOk()->json('data.entitlements.feature_codes');
        $this->assertContains('vehicles.manage', $entitlements);
        $this->postJson('/api/v1/vehicles', [], $headers)->assertStatus(422);
        $this->getJson('/api/v1/gps/configuration', $headers)->assertForbidden()->assertJsonPath('error.code', 'subscription_feature_denied');

        $this->loginPlatformAdmin();
        $this->postJson('/api/v1/platform/saas/features', [
            'code' => 'vehicles.manage',
            'name' => 'Vehicles',
            'description' => 'Fleet vehicles for this company.',
            'module_group' => 'fleet',
            'availability' => 'available',
            'is_active' => false,
            'sort_order' => 11,
        ])->assertCreated();

        $this->flushSession();
        $after = $this->getJson('/api/v1/subscription/entitlements', $headers)->assertOk()->json('data.entitlements.feature_codes');
        $this->assertContains('vehicles.manage', $after);
        $this->postJson('/api/v1/vehicles', [], $headers)->assertStatus(422);

        $this->loginPlatformAdmin();
        $this->postJson('/api/v1/platform/saas/plans', [
            'code' => 'CAT_BLOCK',
            'name' => 'Blocked grant',
            'version' => [
                'price_monthly' => '100.00',
                'price_yearly' => '1000.00',
                'trial_enabled' => false,
                'feature_codes' => ['vehicles.manage'],
            ],
        ])->assertStatus(422)->assertJsonPath('error.code', 'saas_feature_unknown');

        $this->putJson('/api/v1/platform/settings', ['default_currency' => 'USD'])->assertStatus(422);
        $this->putJson('/api/v1/platform/settings', ['live_gateway_enabled' => true])->assertStatus(422)->assertJsonPath('error.code', 'saas_setting_locked');
        $this->putJson('/api/v1/platform/settings', ['proration_enabled' => true])->assertStatus(422)->assertJsonPath('error.code', 'saas_setting_locked');
        $this->putJson('/api/v1/platform/settings', [
            'default_timezone' => 'Asia/Kolkata',
            'reminder_days' => [14, 7],
        ])->assertOk()->assertJsonPath('data.settings.default_currency', 'INR')
            ->assertJsonPath('data.settings.live_gateway_enabled', false)
            ->assertJsonPath('data.settings.proration_enabled', false)
            ->assertJsonPath('data.settings.reminder_days', [14, 7]);

        $this->getJson('/api/v1/platform/settings')->assertOk()
            ->assertJsonPath('data.settings.reminder_days', [14, 7])
            ->assertJsonPath('data.settings.default_timezone', 'Asia/Kolkata')
            ->assertJsonPath('data.settings.automatic_renewal_charges_enabled', false);
    }
}
