<?php

namespace Tests\Feature\Platform;

use App\Domain\Platform\Models\PlatformNotification;
use App\Domain\Tenancy\Enums\PlatformRole;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\SaasTestHelpers;
use Tests\TestCase;

class PlatformNotificationsAndSupportTest extends TestCase
{
    use RefreshDatabase;
    use SaasTestHelpers;

    public function test_tickets_stay_in_company_and_reminders_use_saved_days(): void
    {
        $admin = $this->loginPlatformAdmin();
        $company = $this->company('Notify Haulage', 'NT_HAUL', 'notify.owner@transportpro.test', '9000004511');
        $other = $this->company('Other Haulage', 'NT_OTHER', 'other.owner@transportpro.test', '9000004512');

        $this->flushSession();
        $token = $this->mobile('notify.owner@transportpro.test');
        $headers = ['Authorization' => 'Bearer '.$token, 'X-Company-Id' => (string) $company['id']];
        $ticket = $this->postJson('/api/v1/support/tickets', [
            'subject' => 'Cannot see invoice',
            'body' => 'The invoice list is empty.',
            'priority' => 'high',
        ], $headers)->assertCreated()->json('data.ticket');

        $this->getJson('/api/v1/support/tickets/'.$ticket['id'], [
            'Authorization' => 'Bearer '.$this->mobile('other.owner@transportpro.test'),
            'X-Company-Id' => (string) $other['id'],
        ])->assertNotFound();

        $driver = User::factory()->create(['password' => Hash::make('Password1!')]);
        CompanyMembership::factory()->driver()->create(['company_id' => $company['id'], 'user_id' => $driver->id]);
        $this->postJson('/api/v1/support/tickets', [
            'subject' => 'Driver ticket',
            'body' => 'Should be refused.',
        ], ['Authorization' => 'Bearer '.$this->mobile($driver->email), 'X-Company-Id' => (string) $company['id']])
            ->assertForbidden();

        $support = User::factory()->platformAdmin()->create([
            'platform_role' => PlatformRole::Support,
            'password' => Hash::make('Password1!'),
        ]);
        $this->postJson('/api/v1/auth/platform/login', ['login' => $support->email, 'password' => 'Password1!'])->assertOk();
        $this->passPlatformMfa($support);
        $this->putJson('/api/v1/platform/settings', ['reminder_days' => [14]])->assertForbidden();
        $this->postJson('/api/v1/platform/support/tickets/'.$ticket['id'].'/replies', ['body' => 'We are checking the invoice.'])->assertOk();
        $this->patchJson('/api/v1/platform/support/tickets/'.$ticket['id'], [
            'status' => 'resolved',
            'priority' => 'normal',
            'resolution' => 'The invoice is on the billing page.',
        ])->assertOk()->assertJsonPath('data.ticket.status', 'resolved');
        $this->getJson('/api/v1/platform/support/tickets?q=Cannot see invoice')
            ->assertOk()
            ->assertJsonPath('data.tickets.0.number', $ticket['number']);

        $this->flushSession();
        $this->postJson('/api/v1/auth/platform/login', ['login' => $admin->email, 'password' => 'Password1!'])->assertOk();
        $this->passPlatformMfa($admin);
        $listed = $this->getJson('/api/v1/platform/notifications?status=unread')->assertOk();
        $id = $listed->json('data.notifications.0.id');
        $this->assertGreaterThan(0, $listed->json('meta.unread_count'));
        $this->postJson('/api/v1/platform/notifications/'.$id.'/read')->assertOk();
        $this->postJson('/api/v1/platform/notifications/read-all')->assertOk()->assertJsonPath('data.unread_count', 0);

        $plan = $this->postJson('/api/v1/platform/saas/plans', [
            'code' => 'NT_PLAN',
            'name' => 'Notify plan',
            'version' => [
                'price_monthly' => '100.00',
                'price_yearly' => '1000.00',
                'trial_enabled' => true,
                'trial_days' => 7,
                'feature_codes' => ['vehicles.manage'],
            ],
        ])->assertCreated()->json('data.plan');
        $this->postJson('/api/v1/platform/saas/companies/'.$other['id'].'/trial', ['plan_id' => $plan['id']])->assertCreated();
        $this->artisan('saas:process-subscription-states')->assertSuccessful();
        $this->artisan('saas:process-subscription-states')->assertSuccessful();
        $this->assertSame(1, PlatformNotification::query()->where('type', 'expiry_reminder')->count());
        $this->assertTrue(PlatformNotification::query()->where('type', 'subscription_lifecycle')->exists());

        $paid = $this->company('Pending Haulage', 'NT_PAY', 'pending.owner@transportpro.test', '9000004513');
        $subscription = $this->postJson('/api/v1/platform/saas/companies/'.$paid['id'].'/assign', [
            'plan_id' => $plan['id'],
            'billing_interval' => 'monthly',
        ])->assertCreated()->json('data.subscription');
        $this->postJson('/api/v1/platform/saas/subscriptions/'.$subscription['id'].'/invoices')->assertCreated();
        $this->assertTrue(PlatformNotification::query()->where('type', 'payment_pending')->exists());
    }

    /**
     * @return array<string, mixed>
     */
    private function company(string $name, string $code, string $email, string $mobile): array
    {
        return $this->postJson('/api/v1/platform/companies', [
            'company_name' => $name,
            'company_code' => $code,
            'owner_name' => $name.' Owner',
            'owner_email' => $email,
            'owner_mobile' => $mobile,
            'password' => 'Password1!',
        ])->assertCreated()->json('data.company');
    }

    private function mobile(string $login): string
    {
        return $this->postJson('/api/v1/auth/mobile/login', [
            'login' => $login,
            'password' => 'Password1!',
            'device_name' => 'phpunit',
        ])->assertOk()->json('data.token');
    }
}
