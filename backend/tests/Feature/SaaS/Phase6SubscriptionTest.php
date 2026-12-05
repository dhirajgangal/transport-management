<?php

namespace Tests\Feature\SaaS;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\SaaS\Enums\SubscriptionStatus;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\SaaS\Models\SaasFeature;
use App\Domain\SaaS\Models\SaasPaymentAttempt;
use App\Domain\SaaS\Models\SaasPlan;
use App\Domain\SaaS\Models\SaasPlanChangeRequest;
use App\Domain\SaaS\Models\SaasSubscription;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\SaaS\Services\FeatureCatalogService;
use App\Domain\SaaS\Services\PlanService;
use App\Domain\SaaS\Services\SubscriptionLifecycleService;
use App\Domain\Sync\Models\SyncOperation;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\SaasTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class Phase6SubscriptionTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use SaasTestHelpers;
    use TenantTestHelpers;

    public function test_compatibility_open_without_enforcement(): void
    {
        $ctx = $this->seedOperationalFleet('S6C');
        $this->assertFalse((bool) $ctx['company']->subscription_enforcement);

        $this->asOwnerJson($ctx, 'POST', '/api/v1/vehicles', [
            'registration_number' => 'GJ01COMPAT1',
            'vehicle_type_id' => $ctx['vehicle']->vehicle_type_id,
            'ownership_type' => 'owned',
        ])->assertCreated();

        $snap = app(EntitlementService::class)->snapshot($ctx['company']->id);
        $this->assertSame('compatibility_open', $snap->mode);
    }

    public function test_plan_version_creation_and_historical_snapshot_preserved(): void
    {
        $admin = $this->loginPlatformAdmin();
        app(FeatureCatalogService::class)->seedDefaults();
        $created = $this->postJson('/api/v1/platform/saas/plans', [
            'code' => 'START_'.Str::upper(Str::random(3)),
            'name' => 'Starter',
            'version' => [
                'price_monthly' => '499.00',
                'price_yearly' => '4990.00',
                'trial_enabled' => true,
                'trial_days' => 14,
                'limit_vehicles' => 3,
                'feature_codes' => ['vehicles.manage', 'drivers.manage', 'sync.offline'],
            ],
        ])->assertCreated()->json('data.plan');

        $v1 = $created['current_version']['id'];
        $this->postJson('/api/v1/platform/saas/plans/'.$created['id'].'/versions', [
            'price_monthly' => '599.00',
            'price_yearly' => '5990.00',
            'trial_enabled' => true,
            'trial_days' => 7,
            'limit_vehicles' => 5,
            'feature_codes' => ['vehicles.manage', 'drivers.manage', 'trips.manage', 'sync.offline'],
        ])->assertCreated();

        $plan = SaasPlan::query()->with('versions')->findOrFail($created['id']);
        $this->assertSame(2, $plan->versions->count());
        $old = $plan->versions->firstWhere('id', $v1);
        $this->assertFalse((bool) $old->is_current);
        $this->assertSame('499.00', (string) $old->price_monthly);
    }

    public function test_trial_activation_expiry_and_duplicate_protection(): void
    {
        $ctx = $this->seedOperationalFleet('S6T');
        $seed = $this->seedSaasPlan($ctx['owner']);

        $this->asOwnerJson($ctx, 'POST', '/api/v1/subscription/trial', [
            'plan_id' => $seed['plan']->id,
        ])->assertCreated()->assertJsonPath('data.subscription.status', 'trial_active');

        $this->asOwnerJson($ctx, 'POST', '/api/v1/subscription/trial', [
            'plan_id' => $seed['plan']->id,
        ])->assertStatus(409)->assertJsonPath('error.code', 'subscription_concurrent_open');

        $sub = SaasSubscription::query()->where('company_id', $ctx['company']->id)->firstOrFail();
        $sub->forceFill(['trial_ends_at' => now()->subMinute()])->save();
        $this->artisan('saas:process-subscription-states')->assertSuccessful();
        $this->assertSame(SubscriptionStatus::TrialExpired, $sub->fresh()->status);

        $this->asOwnerJson($ctx, 'POST', '/api/v1/subscription/trial', [
            'plan_id' => $seed['plan']->id,
        ])->assertStatus(422)->assertJsonPath('error.code', 'subscription_trial_already_consumed');
    }

    public function test_feature_entitlement_and_role_separation(): void
    {
        $ctx = $this->seedOperationalFleet('S6F');
        $seed = $this->seedSaasPlan($ctx['owner'], features: ['vehicles.manage', 'sync.offline']);
        $this->asOwnerJson($ctx, 'POST', '/api/v1/subscription/trial', ['plan_id' => $seed['plan']->id])->assertCreated();

        $this->expectException(SaaSException::class);
        app(EntitlementService::class)->assertFeature($ctx['company']->id, 'loans');
    }

    public function test_catalog_planned_features_stay_planned_even_if_database_row_is_edited(): void
    {
        $ctx = $this->seedOperationalFleet('S6L');
        $catalog = app(FeatureCatalogService::class);
        $catalog->seedDefaults();

        foreach (['fastag.auto_sync', 'fastag.live_sync', 'eta.provider', 'fastag.gps_reconciliation', 'fastag.balance_alerts'] as $code) {
            try {
                $catalog->upsert([
                    'code' => $code,
                    'name' => $code,
                    'availability' => 'available',
                ], $ctx['owner']);
                $this->fail($code.' was promoted to available');
            } catch (SaaSException $e) {
                $this->assertSame('saas_feature_not_operational', $e->errorCode);
            }
        }

        // A direct row edit must not make the feature sellable. Catalog definition wins.
        SaasFeature::query()
            ->where('code', 'fastag.auto_sync')
            ->update(['availability' => 'available']);

        try {
            app(PlanService::class)->createPlan([
                'code' => 'LIVE_'.Str::upper(Str::random(3)),
                'name' => 'Live sync bundle',
                'version' => [
                    'feature_codes' => ['fastag.auto_sync'],
                    'price_monthly' => '100.00',
                ],
            ], $ctx['owner']);
            $this->fail('Catalog-planned feature was placed on a sellable plan');
        } catch (SaaSException $e) {
            $this->assertSame('saas_feature_not_operational', $e->errorCode);
        }

        // Synthetic sync is catalog-available (non-production adapter only). It is grantable;
        // live bank adapters stay unregistered (fastag_live_api_disabled).
        $this->assertSame(
            ['fastag.sync.synthetic'],
            $catalog->assertEntitlementSafe(['fastag.sync.synthetic']),
        );
    }

    public function test_planned_feature_cannot_be_operational_entitlement(): void
    {
        $ctx = $this->seedOperationalFleet('S6P');
        app(FeatureCatalogService::class)->seedDefaults();
        app(FeatureCatalogService::class)->upsert([
            'code' => 'eta.provider',
            'name' => 'ETA provider',
            'availability' => 'planned',
            'module_group' => 'gps',
        ], $ctx['owner']);
        $this->expectException(SaaSException::class);
        app(PlanService::class)->createPlan([
            'code' => 'ETA_'.Str::upper(Str::random(3)),
            'name' => 'ETA Bundle',
            'version' => [
                'feature_codes' => ['eta.provider'],
                'price_monthly' => '100.00',
            ],
        ], $ctx['owner']);
    }

    public function test_vehicle_quota_enforcement_and_existing_data_preserved(): void
    {
        $ctx = $this->seedOperationalFleet('S6Q');
        $seed = $this->seedSaasPlan($ctx['owner'], limits: [
            'limit_vehicles' => 1,
            'limit_drivers' => 10,
            'limit_users' => 10,
            'limit_storage_bytes' => 50_000_000,
        ]);
        $this->asOwnerJson($ctx, 'POST', '/api/v1/subscription/trial', ['plan_id' => $seed['plan']->id])->assertCreated();

        // Existing vehicle from seed remains; additional create blocked.
        $before = Vehicle::query()->where('company_id', $ctx['company']->id)->count();
        $this->assertGreaterThanOrEqual(1, $before);
        $this->asOwnerJson($ctx, 'POST', '/api/v1/vehicles', [
            'registration_number' => 'GJ01QUOTA2',
            'vehicle_type_id' => $ctx['vehicle']->vehicle_type_id,
            'ownership_type' => 'owned',
        ])->assertStatus(422)->assertJsonPath('error.code', 'subscription_quota_exceeded');

        $this->assertSame($before, Vehicle::query()->where('company_id', $ctx['company']->id)->count());
    }

    public function test_mysql_concurrent_quota_lock(): void
    {
        $ctx = $this->seedOperationalFleet('S6X');
        $seed = $this->seedSaasPlan($ctx['owner'], limits: [
            'limit_vehicles' => 2,
            'limit_drivers' => 10,
            'limit_users' => 10,
            'limit_storage_bytes' => null,
        ]);
        app(SubscriptionLifecycleService::class)->startTrial($ctx['company']->id, $seed['plan']->id, $ctx['owner']);

        // Sequential independent transactions with lockForUpdate — not multi-process.
        $svc = app(EntitlementService::class);
        DB::transaction(function () use ($svc, $ctx): void {
            $svc->assertQuota($ctx['company']->id, 'vehicles');
            Vehicle::factory()->create([
                'company_id' => $ctx['company']->id,
                'registration_number' => 'GJ01CONC1',
                'vehicle_type_id' => $ctx['vehicle']->vehicle_type_id,
            ]);
        });
        $this->expectException(SaaSException::class);
        DB::transaction(function () use ($svc, $ctx): void {
            $svc->assertQuota($ctx['company']->id, 'vehicles');
            Vehicle::factory()->create([
                'company_id' => $ctx['company']->id,
                'registration_number' => 'GJ01CONC2',
                'vehicle_type_id' => $ctx['vehicle']->vehicle_type_id,
            ]);
        });
    }

    public function test_verified_payment_activates_and_rejects_invalid_events(): void
    {
        $ctx = $this->seedOperationalFleet('S6Pay');
        $seed = $this->seedSaasPlan($ctx['owner']);

        $checkout = $this->asOwnerJson($ctx, 'POST', '/api/v1/subscription/checkout', [
            'plan_id' => $seed['plan']->id,
            'billing_interval' => 'monthly',
        ])->assertCreated()->json('data');

        $attemptUuid = $checkout['payment_attempt']['uuid'];
        $ref = $checkout['payment_attempt']['provider_reference'];
        $amount = $checkout['invoice']['total'];

        // Client-side success must not activate.
        $this->assertSame('pending_payment', $checkout['subscription']['status']);

        $bad = $this->signedTestWebhook([
            'event_id' => (string) Str::uuid(),
            'event_type' => 'payment.verified',
            'provider_reference' => $ref,
            'amount' => '1.00',
            'currency' => 'INR',
            'status' => 'verified',
        ]);
        $this->postJson('/api/v1/saas/payment-webhooks/test', $bad['payload'], [
            'X-Saas-Signature' => $bad['signature'],
        ])->assertStatus(422)->assertJsonPath('error.code', 'saas_payment_amount_mismatch');

        $okPayload = [
            'event_id' => (string) Str::uuid(),
            'event_type' => 'payment.verified',
            'provider_reference' => $ref,
            'amount' => $amount,
            'currency' => 'INR',
            'status' => 'verified',
        ];
        $ok = $this->signedTestWebhook($okPayload);
        $this->postJson('/api/v1/saas/payment-webhooks/test', $ok['payload'], [
            'X-Saas-Signature' => $ok['signature'],
        ])->assertOk()->assertJsonPath('data.payment_attempt.status', 'verified');

        $this->assertSame(SubscriptionStatus::Active, SaasSubscription::query()->find($checkout['subscription']['id'])->status);

        // Duplicate event replay returns prior attempt.
        $this->postJson('/api/v1/saas/payment-webhooks/test', $ok['payload'], [
            'X-Saas-Signature' => $ok['signature'],
        ])->assertOk();
        $this->assertSame(1, SaasPaymentAttempt::query()->where('uuid', $attemptUuid)->count());
    }

    public function test_offline_sync_blocked_on_expiry_preserves_pending_ops(): void
    {
        $ctx = $this->seedOperationalFleet('S6S');
        $seed = $this->seedSaasPlan($ctx['owner']);
        $this->asOwnerJson($ctx, 'POST', '/api/v1/subscription/trial', ['plan_id' => $seed['plan']->id])->assertCreated();

        $deviceId = $this->asOwnerJson($ctx, 'POST', '/api/v1/sync/devices', [
            'device_uuid' => (string) Str::uuid(),
            'platform' => 'android',
        ])->assertCreated()->json('data.device.id');

        $opUuid = (string) Str::uuid();
        SyncOperation::query()->create([
            'company_id' => $ctx['company']->id,
            'user_id' => $ctx['owner']->id,
            'sync_device_id' => $deviceId,
            'operation_uuid' => $opUuid,
            'operation_type' => 'trip.create',
            'payload_hash' => hash('sha256', '{}'),
            'payload' => [],
            'status' => 'pending',
        ]);

        $sub = SaasSubscription::query()->where('company_id', $ctx['company']->id)->firstOrFail();
        app(SubscriptionLifecycleService::class)->expireTrial($sub, $ctx['owner']);

        $this->asOwnerJson($ctx, 'POST', '/api/v1/sync/push', [
            'operations' => [[
                'operation_uuid' => (string) Str::uuid(),
                'operation_type' => 'trip.create',
                'payload' => ['vehicle_id' => $ctx['vehicle']->id, 'driver_id' => $ctx['driver']->id],
            ]],
        ], ['X-Sync-Device-Id' => (string) $deviceId])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'subscription_trial_expired')
            ->assertJsonPath('error.details.preserve_pending_operations', true);

        $this->assertSame(1, SyncOperation::query()->where('operation_uuid', $opUuid)->count());

        // Renew via new trial is blocked; paid checkout then verified payment restores sync.
        $checkout = $this->asOwnerJson($ctx, 'POST', '/api/v1/subscription/checkout', [
            'plan_id' => $seed['plan']->id,
            'billing_interval' => 'yearly',
        ])->assertCreated()->json('data');
        $ok = $this->signedTestWebhook([
            'event_id' => (string) Str::uuid(),
            'provider_reference' => $checkout['payment_attempt']['provider_reference'],
            'amount' => $checkout['invoice']['total'],
            'currency' => 'INR',
            'status' => 'verified',
            'event_type' => 'payment.verified',
        ]);
        $this->postJson('/api/v1/saas/payment-webhooks/test', $ok['payload'], [
            'X-Saas-Signature' => $ok['signature'],
        ])->assertOk();

        $boot = $this->asOwnerJson($ctx, 'GET', '/api/v1/sync/bootstrap', [], [
            'X-Sync-Device-Id' => (string) $deviceId,
        ])->assertOk()->json('data.subscription');
        $this->assertTrue($boot['allows_operational_access']);
        $this->assertTrue($boot['pending_ops_preserved_on_entitlement_change']);
    }

    public function test_upgrade_request_and_platform_apply_preserves_old_version_contract(): void
    {
        $ctx = $this->seedOperationalFleet('S6U');
        $admin = $this->loginPlatformAdmin();
        $seed = $this->seedSaasPlan($ctx['owner']);
        $this->seedPaidSubscription($ctx['company']->id, $seed['plan']->id, $ctx['owner']);
        $oldVersionId = $seed['version_id'];

        $new = $this->seedSaasPlan($ctx['owner'], code: 'ENT', limits: [
            'limit_vehicles' => 50,
            'limit_drivers' => 50,
            'limit_users' => 50,
            'limit_storage_bytes' => 100_000_000,
        ], pricing: ['price_monthly' => '1999.00', 'price_yearly' => '19990.00', 'trial_enabled' => true, 'trial_days' => 14]);

        $reqId = $this->asOwnerJson($ctx, 'POST', '/api/v1/subscription/plan-change-requests', [
            'plan_id' => $new['plan']->id,
            'change_type' => 'upgrade',
        ])->assertCreated()->json('data.plan_change_request.id');

        app(TenantContext::class)->clear();
        $this->postJson('/api/v1/platform/saas/companies/'.$ctx['company']->id.'/plan-change-requests/'.$reqId.'/apply')
            ->assertOk();

        $sub = SaasSubscription::query()->withoutGlobalScope('company')->where('company_id', $ctx['company']->id)->firstOrFail();
        $this->assertNotSame($oldVersionId, $sub->saas_plan_version_id);
        $this->assertSame(50, $sub->limits_snapshot['vehicles']);
        $this->assertSame($oldVersionId, SaasPlanChangeRequest::query()->withoutGlobalScope('company')->find($reqId)->from_plan_version_id);
        $this->assertNotNull($admin->id);
    }

    public function test_trial_has_no_billing_cycle_so_plan_change_is_refused(): void
    {
        $ctx = $this->seedOperationalFleet('S6N');
        $seed = $this->seedSaasPlan($ctx['owner']);
        $this->asOwnerJson($ctx, 'POST', '/api/v1/subscription/trial', ['plan_id' => $seed['plan']->id])->assertCreated();
        $new = $this->seedSaasPlan($ctx['owner'], code: 'ENT', pricing: ['price_monthly' => '1999.00', 'price_yearly' => '19990.00', 'trial_enabled' => true, 'trial_days' => 14]);

        $this->asOwnerJson($ctx, 'POST', '/api/v1/subscription/plan-change-requests', [
            'plan_id' => $new['plan']->id,
            'change_type' => 'upgrade',
        ])->assertStatus(422)->assertJsonPath('error.code', 'plan_change_interval_missing');
        $this->assertSame(0, SaasPlanChangeRequest::query()->withoutGlobalScope('company')->count());
    }

    public function test_trial_extension_suspend_and_reactivate_mutate_the_stored_trial(): void
    {
        $ctx = $this->seedOperationalFleet('S6X');
        $seed = $this->seedSaasPlan($ctx['owner']);
        $sub = app(SubscriptionLifecycleService::class)->startTrial(
            $ctx['company']->id,
            $seed['plan']->id,
            $ctx['owner'],
        );
        $this->assertSame(SubscriptionStatus::TrialActive, $sub->status);
        $this->assertNotNull($sub->id);
        $originalEnd = $sub->trial_ends_at->copy();

        $this->loginPlatformAdmin();

        $extended = $this->postJson('/api/v1/platform/saas/subscriptions/'.$sub->id.'/extend-trial', [
            'extra_days' => 9,
        ])->assertOk();
        $this->assertSame($sub->id, $extended->json('data.subscription.id'));
        $this->assertSame('trial_active', $extended->json('data.subscription.status'));
        $sub->refresh();
        $this->assertTrue($sub->trial_ends_at->equalTo($originalEnd->addDays(9)));

        $suspended = $this->postJson('/api/v1/platform/saas/subscriptions/'.$sub->id.'/suspend')->assertOk();
        $this->assertSame($sub->id, $suspended->json('data.subscription.id'));
        $this->assertSame('suspended', $suspended->json('data.subscription.status'));
        $this->assertNotNull($sub->fresh()->suspended_at);

        $reactivated = $this->postJson('/api/v1/platform/saas/subscriptions/'.$sub->id.'/reactivate')->assertOk();
        $this->assertSame($sub->id, $reactivated->json('data.subscription.id'));
        $this->assertSame('active', $reactivated->json('data.subscription.status'));
        $fresh = $sub->fresh();
        $this->assertSame(SubscriptionStatus::Active, $fresh->status);
        $this->assertNull($fresh->suspended_at);
    }

    public function test_cross_tenant_subscription_isolation(): void
    {
        $a = $this->seedOperationalFleet('S6A');
        $b = $this->seedOperationalFleet('S6B');
        $seed = $this->seedSaasPlan($a['owner']);
        $this->asOwnerJson($a, 'POST', '/api/v1/subscription/trial', ['plan_id' => $seed['plan']->id])->assertCreated();
        $subId = SaasSubscription::query()->where('company_id', $a['company']->id)->value('id');

        $this->asOwnerJson($b, 'GET', '/api/v1/subscription/current')
            ->assertOk()
            ->assertJsonPath('data.subscription', null);

        $this->asOwnerJson($b, 'GET', '/api/v1/subscription/payments/'.Str::uuid())
            ->assertNotFound();

        $this->assertNotNull($subId);
    }

    public function test_driver_cannot_manage_subscription_billing(): void
    {
        $ctx = $this->seedOperationalFleet('S6D');
        $seed = $this->seedSaasPlan($ctx['owner']);
        $this->asDriverJson($ctx, 'POST', '/api/v1/subscription/trial', [
            'plan_id' => $seed['plan']->id,
        ])->assertForbidden();
    }
}
