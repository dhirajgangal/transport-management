<?php

namespace Tests\Feature\SaaS;

use App\Domain\SaaS\Models\SaasPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SetupUatPlansCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_newly_registered_company_can_start_a_trial_with_offline_sync(): void
    {
        $this->seed();
        User::factory()->platformAdmin()->create();

        $this->artisan('saas:setup-uat-plans')->assertSuccessful();
        $this->artisan('saas:setup-uat-plans')->assertSuccessful();
        $this->assertSame(1, SaasPlan::query()->where('code', 'TRIAL')->count());

        $registered = $this->postJson('/api/v1/auth/register-company', [
            'company_name' => 'New Client', 'company_code' => 'NEWCLIENT', 'owner_name' => 'Owner',
            'owner_email' => 'owner@newclient.test', 'owner_mobile' => '9876500011',
            'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password',
        ])->assertCreated();

        $token = $this->postJson('/api/v1/auth/mobile/login', [
            'login' => 'owner@newclient.test', 'password' => 'a-long-test-password',
            'device_uuid' => 'new-client-device-1', 'device_name' => 'Test', 'platform' => 'android',
        ])->assertOk()->json('data.token');
        $headers = ['Authorization' => 'Bearer '.$token, 'X-Company-Id' => (string) $registered->json('data.company.id')];

        $plans = $this->getJson('/api/v1/subscription/plans', $headers)->assertOk();
        $this->assertSame(['TRIAL', 'UAT'], array_column($plans->json('data.plans'), 'code'));

        $this->postJson('/api/v1/subscription/trial', ['plan_id' => $plans->json('data.plans.0.id')], $headers)
            ->assertCreated();

        $entitlements = $this->getJson('/api/v1/subscription/current', $headers)->assertOk()->json('data.entitlements');
        $this->assertTrue($entitlements['allows_operational_access']);
        $this->assertContains('sync.offline', $entitlements['feature_codes']);
    }
}
