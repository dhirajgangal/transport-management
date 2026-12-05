<?php

namespace Tests\Feature\SaaS;

use App\Domain\SaaS\Models\SaasSubscription;
use App\Domain\SaaS\Services\FeatureCatalogService;
use App\Domain\SaaS\Services\PlanService;
use App\Domain\SaaS\Services\SubscriptionLifecycleService;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\TenantContext;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScheduledExpiryTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_scheduled_run_expires_trials_and_paid_periods_without_a_tenant_context(): void
    {
        app(FeatureCatalogService::class)->seedDefaults();
        $admin = User::factory()->platformAdmin()->create();
        $plan = app(PlanService::class)->createPlan(['code' => 'EXP', 'name' => 'Expiry', 'version' => [
            'price_monthly' => '100.00', 'price_yearly' => '1000.00', 'trial_enabled' => true, 'trial_days' => 14, 'currency' => 'INR',
            'limit_vehicles' => 1, 'limit_drivers' => 1, 'limit_users' => 3, 'limit_storage_bytes' => 1000, 'feature_codes' => ['vehicles.manage'],
        ]], $admin);
        $life = app(SubscriptionLifecycleService::class);
        $trial = $life->startTrial(Company::factory()->create()->id, $plan->id, $admin);
        $paid = $life->startTrial(Company::factory()->create()->id, $plan->id, $admin);
        $trial->forceFill(['trial_ends_at' => now()->subDay()])->save();
        $paid->forceFill(['status' => 'active', 'current_period_end' => now()->subDay()])->save();
        app(TenantContext::class)->clear();

        $this->artisan('saas:process-subscription-states')->assertSuccessful();

        $status = fn (int $id) => SaasSubscription::query()->withoutGlobalScope('company')->findOrFail($id)->status->value;
        $this->assertSame('trial_expired', $status($trial->id));
        $this->assertSame('expired', $status($paid->id));
    }
}
