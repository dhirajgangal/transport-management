<?php

namespace Tests\Support;

use App\Domain\SaaS\Enums\BillingInterval;
use App\Domain\SaaS\Models\SaasPlan;
use App\Domain\SaaS\Models\SaasSubscription;
use App\Domain\SaaS\Services\FeatureCatalogService;
use App\Domain\SaaS\Services\PlanService;
use App\Domain\SaaS\Services\SubscriptionLifecycleService;
use App\Domain\Tenancy\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

trait SaasTestHelpers
{
    /**
     * @param  list<string>|null  $features
     * @param  array<string, mixed>  $limits
     * @param  array<string, mixed>  $pricing
     * @return array{plan: SaasPlan, version_id: int}
     */
    protected function seedSaasPlan(
        User $actor,
        string $code = 'GROWTH',
        ?array $features = null,
        array $limits = ['limit_vehicles' => 2, 'limit_drivers' => 2, 'limit_users' => 5, 'limit_storage_bytes' => 10_000_000],
        array $pricing = ['price_monthly' => '999.00', 'price_yearly' => '9990.00', 'trial_enabled' => true, 'trial_days' => 14],
    ): array {
        app(FeatureCatalogService::class)->seedDefaults();
        $featureCodes = $features ?? [
            'vehicles.manage', 'drivers.manage', 'trips.manage', 'diesel.manage', 'expenses.manage',
            'accounting.core', 'sync.offline', 'reports', 'exports', 'imports',
        ];
        $plan = app(PlanService::class)->createPlan([
            'code' => $code.'_'.Str::upper(Str::random(4)),
            'name' => 'Test '.$code,
            'description' => 'Synthetic test plan',
            'version' => array_merge($pricing, $limits, [
                'currency' => 'INR',
                'feature_codes' => $featureCodes,
            ]),
        ], $actor);

        return [
            'plan' => $plan->fresh(['currentVersion']),
            'version_id' => (int) $plan->fresh()->currentVersion->id,
        ];
    }

    /** An active monthly subscription. Unlike a trial, it has a billing cycle to compare plan prices on. */
    protected function seedPaidSubscription(int $companyId, int $planId, User $actor): SaasSubscription
    {
        $lifecycle = app(SubscriptionLifecycleService::class);

        return $lifecycle->activatePaid($lifecycle->beginCheckout($companyId, $planId, BillingInterval::Monthly, $actor), $actor);
    }

    protected function enableCompanyEnforcement(Company $company): void
    {
        $company->forceFill([
            'subscription_enforcement' => true,
            'subscription_onboarded_at' => now(),
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{signature: string, payload: array<string, mixed>}
     */
    protected function signedTestWebhook(array $payload): array
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $sig = hash_hmac('sha256', $body, (string) config('saas.test_provider.webhook_secret'));

        return ['signature' => $sig, 'payload' => $payload];
    }

    protected function loginPlatformAdmin(): User
    {
        $admin = User::factory()->platformAdmin()->create([
            'password' => Hash::make('Password1!'),
        ]);
        $this->postJson('/api/v1/auth/platform/login', [
            'login' => $admin->email,
            'password' => 'Password1!',
        ])->assertOk();
        $this->passPlatformMfa($admin);

        return $admin;
    }
}
