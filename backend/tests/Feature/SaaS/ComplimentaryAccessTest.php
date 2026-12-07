<?php

namespace Tests\Feature\SaaS;

use App\Domain\SaaS\Models\SaasInvoice;
use App\Domain\SaaS\Models\SaasPaymentAttempt;
use App\Domain\SaaS\Models\SaasSubscription;
use App\Domain\Tenancy\Enums\PlatformRole;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\TenantContext;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\SaasTestHelpers;
use Tests\TestCase;

class ComplimentaryAccessTest extends TestCase
{
    use RefreshDatabase;
    use SaasTestHelpers;

    public function test_a_registered_company_with_lifetime_access_records_business_data_and_never_expires(): void
    {
        $a = $this->registerCompany('FREE-A', '9000008001');
        $b = $this->registerCompany('FREE-B', '9000008002');
        $this->tenant($a)->postJson('/api/v1/vehicles', ['registration_number' => 'GJ01AA0001', 'ownership_type' => 'owned'])
            ->assertForbidden()->assertJsonPath('error.code', 'subscription_missing');

        $this->asPlatform();
        $this->grant($a['company_id'], ['all_features' => true, 'lifetime' => true])
            ->assertCreated()
            ->assertJsonPath('data.access_type', 'lifetime')
            ->assertJsonPath('data.subscription.current_period_end', null)
            ->assertJsonPath('data.subscription.price_snapshot', null)
            ->assertJsonPath('data.entitlements.limits.vehicles', null);
        $features = $this->getJson($this->path($a['company_id'], '/../subscription'))->json('data.entitlements.feature_codes');
        $this->assertContains('sync.offline', $features);
        foreach (['fastag.live_sync', 'eta.provider', 'fastag.auto_sync', 'fastag.sync.synthetic'] as $never) {
            $this->assertNotContains($never, $features);
        }
        $this->assertDatabaseHas('audit_events', ['company_id' => $a['company_id'], 'action' => 'saas.complimentary.granted']);

        // Years later nothing has expired it, and no scheduled run touches it.
        $this->travel(5)->years();
        $this->artisan('saas:process-subscription-states')->assertSuccessful();
        $a = $this->signInAgain($a);
        $b = $this->signInAgain($b);

        $this->tenant($a)->postJson('/api/v1/vehicles', ['registration_number' => 'GJ01AA0001', 'ownership_type' => 'owned'])->assertCreated();
        $this->tenant($a)->postJson('/api/v1/drivers', ['name' => 'Free Driver', 'mobile' => '9000008101'])->assertCreated();
        $this->tenant($a)->postJson('/api/v1/parties', ['name' => 'Free Party'])->assertCreated();
        $device = $this->tenant($a)->postJson('/api/v1/sync/devices', ['device_uuid' => (string) Str::uuid(), 'platform' => 'android'])
            ->assertSuccessful()->json('data.device.id');
        $this->tenant($a)->postJson('/api/v1/sync/push', ['sync_device_id' => $device, 'operations' => [[
            'operation_uuid' => (string) Str::uuid(), 'operation_type' => 'trip.create',
            'client_entity_uuid' => (string) Str::uuid(), 'payload' => ['planned_start_date' => now()->toDateString()],
        ]]])->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        $this->tenant($a)->getJson('/api/v1/subscription/current')->assertOk()
            ->assertJsonPath('data.subscription.access_type', 'lifetime')
            ->assertJsonMissingPath('data.subscription.complimentary_reason');

        // Free access is per company: the other one is as locked as before.
        $this->tenant($b)->postJson('/api/v1/parties', ['name' => 'Locked'])
            ->assertForbidden()->assertJsonPath('error.code', 'subscription_missing');
        // A member of one company cannot borrow the other's access.
        $this->tenant(['token' => $b['token'], 'company_id' => $a['company_id']])->postJson('/api/v1/parties', ['name' => 'Borrowed'])
            ->assertForbidden();
    }

    public function test_temporary_access_ends_on_its_date_and_can_be_extended(): void
    {
        $a = $this->registerCompany('TEMP-A', '9000008003');
        $this->travelTo('2027-01-10 06:00:00');
        $this->asPlatform();
        $this->grant($a['company_id'], ['all_features' => true, 'expires_on' => '2027-01-09'])->assertStatus(422);
        $this->grant($a['company_id'], ['all_features' => true])->assertStatus(422);
        $this->grant($a['company_id'], ['all_features' => true, 'lifetime' => true, 'duration_days' => 5])->assertStatus(422);
        // The last day is a whole day in the company's timezone.
        $this->grant($a['company_id'], ['all_features' => true, 'expires_on' => '2027-01-20'])
            ->assertCreated()->assertJsonPath('data.access_type', 'complimentary')
            ->assertJsonPath('data.entitlements.expires_at', '2027-01-20T18:29:59+00:00');
        $this->grant($a['company_id'], ['all_features' => true, 'lifetime' => true])
            ->assertStatus(409)->assertJsonPath('error.code', 'complimentary_already_active');

        // A reminder for free access is not worded as a payment or renewal.
        $this->travelTo('2027-01-13 06:00:00');
        $this->artisan('saas:process-subscription-states')->assertSuccessful();
        $this->assertDatabaseHas('platform_notifications', ['type' => 'expiry_reminder', 'title' => 'Free access ends in 7 days']);
        $this->assertDatabaseMissing('platform_notifications', ['title' => 'Renewal due in 7 days']);

        $this->travelTo('2027-01-20 18:00:00');
        $a = $this->signInAgain($a);
        $this->tenant($a)->postJson('/api/v1/parties', ['name' => 'Last day'])->assertCreated();
        // Past the end it locks at once, before the scheduled command runs.
        $this->travelTo('2027-01-20 18:31:00');
        $this->tenant($a)->postJson('/api/v1/parties', ['name' => 'Too late'])
            ->assertForbidden()->assertJsonPath('error.code', 'subscription_expired');
        $this->artisan('saas:process-subscription-states')->assertSuccessful();
        $this->assertSame('expired', $this->latest($a['company_id'])->status->value);

        $this->asPlatform();
        $this->getJson('/api/v1/platform/companies?access=expired')->assertOk()->assertJsonPath('meta.total', 1);
        $this->post_($a['company_id'], '/extend', ['expires_on' => '2027-02-28'])->assertOk()->assertJsonPath('data.access_type', 'complimentary');
        $this->post_($a['company_id'], '/extend', ['expires_on' => '2027-02-01'])->assertStatus(422);
        $this->post_($a['company_id'], '/extend', ['lifetime' => true])->assertOk()->assertJsonPath('data.access_type', 'lifetime');
        $this->post_($a['company_id'], '/extend', ['duration_days' => 30])
            ->assertStatus(422)->assertJsonPath('error.code', 'complimentary_already_lifetime');
        $this->tenant($a)->postJson('/api/v1/parties', ['name' => 'Back again'])->assertCreated();
    }

    public function test_features_and_limits_are_enforced_and_can_be_changed(): void
    {
        $a = $this->registerCompany('LIM-A', '9000008004');
        $this->asPlatform();
        foreach (['fastag.live_sync', 'eta.provider', 'made.up'] as $code) {
            $this->grant($a['company_id'], ['feature_codes' => ['vehicles.manage', $code], 'lifetime' => true])->assertStatus(422);
        }
        $this->assertDatabaseCount('saas_subscriptions', 0);

        $this->grant($a['company_id'], ['feature_codes' => ['vehicles.manage'], 'limits' => ['vehicles' => 1], 'lifetime' => true])
            ->assertCreated()
            ->assertJsonPath('data.entitlements.limits.vehicles', 1)
            ->assertJsonPath('data.entitlements.limits.drivers', null);

        $vehicle = fn (string $number) => $this->tenant($a)->postJson('/api/v1/vehicles', ['registration_number' => $number, 'ownership_type' => 'owned']);
        $vehicle('GJ01BB0001')->assertCreated();
        $vehicle('GJ01BB0002')->assertStatus(422)->assertJsonPath('error.code', 'subscription_quota_exceeded');
        $this->tenant($a)->postJson('/api/v1/drivers', ['name' => 'No feature', 'mobile' => '9000008104'])
            ->assertForbidden()->assertJsonPath('error.code', 'subscription_feature_denied');

        $this->asPlatform();
        $this->patchJson($this->path($a['company_id']), [
            'feature_codes' => ['vehicles.manage', 'drivers.manage', 'sync.offline'],
            'limits' => ['vehicles' => null],
            'reason' => 'Fleet grew',
        ])->assertOk()->assertJsonPath('data.entitlements.limits.vehicles', null);
        $vehicle('GJ01BB0002')->assertCreated();
        $this->tenant($a)->postJson('/api/v1/drivers', ['name' => 'Now allowed', 'mobile' => '9000008104'])->assertCreated();

        $this->asPlatform();
        $history = $this->getJson($this->path($a['company_id']))->assertOk()->json('data.history.0');
        $this->assertSame(['complimentary.updated', 'complimentary.granted'], array_column($history['events'], 'event_type'));
        $this->assertSame('Fleet grew', $history['events'][0]['reason']);
    }

    public function test_paid_converts_to_free_and_back_without_losing_billing_history(): void
    {
        $a = $this->registerCompany('CONV-A', '9000008005');
        $actor = User::factory()->create();
        $plan = $this->seedSaasPlan($actor)['plan'];

        // A paid company with a paid invoice, then one renewal invoice left open with a checkout pending.
        app(TenantContext::class)->set($a['company_id'], null, 'owner');
        $paid = $this->seedPaidSubscription($a['company_id'], $plan->id, $actor);
        app(TenantContext::class)->clear();
        $this->asPlatform();
        $this->postJson("/api/v1/platform/saas/subscriptions/{$paid->id}/invoices")->assertCreated();
        // Invoice numbers are unique per subscription per second.
        $this->travel(2)->seconds();
        $checkout = $this->tenant($a)->postJson('/api/v1/subscription/renew')->assertOk()->json('data.payment_attempt');
        $invoices = SaasInvoice::withoutGlobalScopes()->where('company_id', $a['company_id'])->count();

        $this->asPlatform();
        $free = $this->grant($a['company_id'], ['plan_id' => $plan->id, 'lifetime' => true])
            ->assertCreated()
            ->assertJsonPath('data.entitlements.limits.vehicles', 2)
            ->json('data.subscription.id');
        $this->assertSame('cancelled', SaasSubscription::withoutGlobalScopes()->find($paid->id)->status->value);
        $this->assertSame($invoices, SaasInvoice::withoutGlobalScopes()->where('company_id', $a['company_id'])->count());
        $this->getJson($this->path($a['company_id']))->assertJsonPath('data.unpaid_invoices', $invoices);

        // No payable invoice, renewal or plan change can be made for free access.
        $this->postJson("/api/v1/platform/saas/subscriptions/{$free}/invoices")->assertStatus(422)->assertJsonPath('error.code', 'subscription_complimentary');
        $this->postJson("/api/v1/platform/saas/subscriptions/{$free}/renew")->assertStatus(422)->assertJsonPath('error.code', 'subscription_complimentary');
        $this->tenant($a)->postJson('/api/v1/subscription/renew')->assertStatus(422)->assertJsonPath('error.code', 'subscription_complimentary');
        $this->tenant($a)->postJson('/api/v1/subscription/checkout', ['plan_id' => $plan->id, 'billing_interval' => 'monthly'])->assertStatus(409);

        // A late payment for the replaced subscription is recorded but does not bring it back.
        $this->webhook($checkout['provider_reference'], '999.00')->assertSuccessful();
        $this->assertSame('cancelled', SaasSubscription::withoutGlobalScopes()->find($paid->id)->status->value);
        $this->assertSame('verified', SaasPaymentAttempt::withoutGlobalScopes()->where('uuid', $checkout['uuid'])->value('status'));

        $this->asPlatform();
        $this->getJson('/api/v1/platform/companies?access=lifetime')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/platform/companies?access=paid')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/platform/saas/subscriptions?access=complimentary')->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.subscriptions.0.access_type', 'lifetime')
            ->assertJsonPath('data.counts.complimentary', 1)
            ->assertJsonPath('data.counts.active', 0);

        $this->post_($a['company_id'], '/convert-to-paid', [
            'plan_id' => $plan->id, 'billing_interval' => 'monthly', 'payment_reference' => 'UTR-1001',
        ])->assertOk()->assertJsonPath('data.access_type', 'paid')->assertJsonPath('data.invoice.total', '999.00');
        $this->assertSame('superseded_by_paid', SaasSubscription::withoutGlobalScopes()->find($free)->cancel_reason);
        $this->getJson('/api/v1/platform/companies?access=paid')->assertJsonPath('meta.total', 1);
        $this->tenant($a)->postJson('/api/v1/parties', ['name' => 'Paying now'])->assertCreated();
    }

    public function test_converting_without_payment_waits_for_it(): void
    {
        $a = $this->registerCompany('CONV-B', '9000008006');
        $plan = $this->seedSaasPlan(User::factory()->create())['plan'];
        $this->asPlatform();
        $this->grant($a['company_id'], ['all_features' => true, 'duration_days' => 30])->assertCreated();
        $this->post_($a['company_id'], '/convert-to-paid', ['plan_id' => $plan->id, 'billing_interval' => 'yearly'])
            ->assertOk()->assertJsonPath('data.access_type', 'pending_payment')->assertJsonPath('data.invoice.status', 'issued');
        $this->tenant($a)->postJson('/api/v1/parties', ['name' => 'Waiting'])
            ->assertForbidden()->assertJsonPath('error.code', 'subscription_pending_payment');
    }

    public function test_revoking_locks_writes_keeps_data_and_allows_a_new_grant(): void
    {
        $a = $this->registerCompany('REV-A', '9000008007');
        $this->asPlatform();
        $this->post_($a['company_id'], '/revoke', [])->assertStatus(409)->assertJsonPath('error.code', 'complimentary_not_active');
        $this->grant($a['company_id'], ['all_features' => true, 'lifetime' => true])->assertCreated();
        $this->tenant($a)->postJson('/api/v1/parties', ['name' => 'Kept'])->assertCreated();

        $this->asPlatform();
        $this->postJson($this->path($a['company_id'], '/revoke'), [])->assertStatus(422);
        $this->post_($a['company_id'], '/revoke', ['reason' => 'Pilot ended'])->assertOk()->assertJsonPath('data.access_type', 'cancelled');
        $this->post_($a['company_id'], '/extend', ['lifetime' => true])->assertStatus(409);

        $this->tenant($a)->postJson('/api/v1/parties', ['name' => 'Refused'])
            ->assertForbidden()->assertJsonPath('error.code', 'subscription_cancelled');
        $this->tenant($a)->getJson('/api/v1/parties')->assertOk()->assertJsonFragment(['name' => 'Kept']);
        $this->assertDatabaseHas('audit_events', ['company_id' => $a['company_id'], 'action' => 'saas.complimentary.revoked']);

        $this->asPlatform();
        $this->grant($a['company_id'], ['all_features' => true, 'lifetime' => true])->assertCreated();
        $this->assertCount(2, $this->getJson($this->path($a['company_id']))->json('data.history'));
    }

    public function test_only_a_platform_super_admin_changes_free_access(): void
    {
        $a = $this->registerCompany('ROLE-A', '9000008008');
        $body = ['all_features' => true, 'lifetime' => true, 'reason' => 'Self service'];

        $this->tenant($a)->postJson($this->path($a['company_id']), $body)->assertStatus(403);

        $this->asPlatform(PlatformRole::Support);
        $this->getJson($this->path($a['company_id']))->assertOk();
        foreach (['', '/extend', '/revoke', '/convert-to-paid'] as $suffix) {
            $this->postJson($this->path($a['company_id'], $suffix), $body)
                ->assertForbidden()->assertJsonPath('error.code', 'platform_role_forbidden');
        }
        $this->patchJson($this->path($a['company_id']), $body)->assertForbidden();
        $this->assertDatabaseCount('saas_subscriptions', 0);
    }

    private function path(int $companyId, string $suffix = ''): string
    {
        // "/../subscription" reads the company's subscription next to the complimentary routes.
        $base = "/api/v1/platform/saas/companies/{$companyId}";

        return $suffix === '/../subscription' ? "{$base}/subscription" : "{$base}/complimentary{$suffix}";
    }

    /** @param array<string, mixed> $data */
    private function grant(int $companyId, array $data)
    {
        return $this->postJson($this->path($companyId), $data + ['reason' => 'Founding customer']);
    }

    /** @param array<string, mixed> $data */
    private function post_(int $companyId, string $suffix, array $data)
    {
        return $this->postJson($this->path($companyId, $suffix), $data + ['reason' => 'Agreed with owner']);
    }

    private function latest(int $companyId): SaasSubscription
    {
        return SaasSubscription::withoutGlobalScopes()->where('company_id', $companyId)->orderByDesc('id')->firstOrFail();
    }

    /**
     * Mobile tokens expire after 30 days, so a test that moves the clock signs in again.
     *
     * @param  array{email: string, token: string, company_id: int}  $company
     * @return array{email: string, token: string, company_id: int}
     */
    private function signInAgain(array $company): array
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->flushHeaders();
        app(TenantContext::class)->clear();
        $login = $this->postJson('/api/v1/auth/mobile/login', [
            'login' => $company['email'], 'password' => 'Password1!', 'device_uuid' => (string) Str::uuid(),
        ])->assertOk();

        return ['token' => (string) $login->json('data.token')] + $company;
    }

    /** @return array{email: string, token: string, company_id: int} */
    private function registerCompany(string $code, string $mobile): array
    {
        $email = strtolower($code).'@transportpro.test';
        $this->postJson('/api/v1/auth/register-company', [
            'company_name' => $code.' Haulage', 'company_code' => $code, 'owner_name' => 'Owner '.$code,
            'owner_email' => $email, 'owner_mobile' => $mobile,
            'password' => 'Password1!', 'password_confirmation' => 'Password1!',
        ])->assertCreated();

        return $this->signInAgain(['email' => $email, 'token' => '', 'company_id' => (int) Company::query()->where('code', $code)->value('id')]);
    }

    /** @param array{token: string, company_id: int} $company */
    private function tenant(array $company): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->flushHeaders();
        app(TenantContext::class)->clear();

        return $this->withHeaders([
            'Authorization' => 'Bearer '.$company['token'],
            'X-Company-Id' => (string) $company['company_id'],
        ]);
    }

    private function asPlatform(PlatformRole $role = PlatformRole::SuperAdmin): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->flushHeaders();
        app(TenantContext::class)->clear();
        $admin = User::factory()->platformAdmin()->create(['password' => Hash::make('Password1!'), 'platform_role' => $role]);
        $this->postJson('/api/v1/auth/platform/login', ['login' => $admin->email, 'password' => 'Password1!'])->assertOk();
        $this->passPlatformMfa($admin);
    }

    private function webhook(string $reference, string $amount)
    {
        $signed = $this->signedTestWebhook([
            'event_id' => (string) Str::uuid(), 'event_type' => 'payment.succeeded', 'provider_reference' => $reference,
            'amount' => $amount, 'currency' => 'INR', 'status' => 'paid',
        ]);
        $this->flushHeaders();

        return $this->postJson('/api/v1/saas/payment-webhooks/test', $signed['payload'], ['X-Saas-Signature' => $signed['signature']]);
    }
}
