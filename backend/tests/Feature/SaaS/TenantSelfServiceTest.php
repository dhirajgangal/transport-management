<?php

namespace Tests\Feature\SaaS;

use App\Domain\Platform\Models\SupportTicket;
use App\Domain\Platform\Services\SupportTicketService;
use App\Domain\Tenancy\Services\TenantContext;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\SaasTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class TenantSelfServiceTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use SaasTestHelpers;
    use TenantTestHelpers;

    public function test_registration_then_trial_uses_the_plan_length(): void
    {
        $plan = $this->seedSaasPlan(User::factory()->create())['plan'];
        $this->postJson('/api/v1/auth/register-company', [
            'company_name' => 'Synthetic Haulage', 'company_code' => 'SYN-REG', 'owner_name' => 'Synthetic Owner',
            'owner_email' => 'syn.owner@transportpro.test', 'owner_mobile' => '9000007001',
            'password' => 'Password1!', 'password_confirmation' => 'Password1!',
        ])->assertCreated();
        $login = $this->postJson('/api/v1/auth/mobile/login', [
            'login' => 'syn.owner@transportpro.test', 'password' => 'Password1!', 'device_uuid' => (string) Str::uuid(),
        ])->assertOk();
        $headers = ['Authorization' => 'Bearer '.$login->json('data.token'), 'X-Company-Id' => (string) $login->json('data.memberships.0.company.id')];
        app(TenantContext::class)->clear();

        // No trial yet: nothing can be recorded, whatever the module.
        foreach (['/api/v1/vehicles', '/api/v1/parties', '/api/v1/trips', '/api/v1/trip-expenses'] as $path) {
            $this->postJson($path, [], $headers)->assertForbidden()->assertJsonPath('error.code', 'subscription_missing');
        }
        $this->patchJson('/api/v1/company', ['city' => 'Rajkot'], $headers)->assertOk();

        $this->postJson('/api/v1/subscription/trial', ['plan_id' => $plan->id, 'trial_days' => 365], $headers)
            ->assertCreated()->assertJsonPath('data.subscription.plan_name', $plan->name);
        $ends = $this->getJson('/api/v1/subscription/current', $headers)->assertOk()->json('data.subscription.trial_ends_at');
        $this->assertLessThan(15, now()->diffInDays($ends));
        $this->getJson('/api/v1/dashboard/operations', $headers)->assertOk();

        // Past its end the trial locks at once, and there is no second one.
        $this->travel(15)->days();
        $this->postJson('/api/v1/parties', [], $headers)->assertForbidden()->assertJsonPath('error.code', 'subscription_trial_expired');
        $this->getJson('/api/v1/subscription/current', $headers)->assertOk();
        $this->artisan('saas:process-subscription-states')->assertSuccessful();
        app(TenantContext::class)->clear();
        $this->postJson('/api/v1/subscription/trial', ['plan_id' => $plan->id], $headers)
            ->assertStatus(422)->assertJsonPath('error.code', 'subscription_trial_already_consumed');
    }

    public function test_only_an_owner_changes_company_settings(): void
    {
        $ctx = $this->seedOperationalFleet('TSS2');
        $body = ['key' => 'synthetic', 'value' => ['a' => 1]];
        $this->asStaffJson($ctx, 'PUT', '/api/v1/company/settings', $body)->assertForbidden();
        $this->asDriverJson($ctx, 'PUT', '/api/v1/company/settings', $body)->assertForbidden();
        $this->asOwnerJson($ctx, 'PUT', '/api/v1/company/settings', $body)->assertOk();
    }

    public function test_support_posts_once_and_notices_stay_within_company_and_role(): void
    {
        $ctx = $this->seedOperationalFleet('TSS');
        $other = $this->seedOperationalFleet('TSO');
        $key = (string) Str::uuid();
        $body = ['subject' => 'Help', 'body' => 'Synthetic question'];
        foreach ([1, 2] as $ignored) {
            $this->withHeader('Idempotency-Key', $key);
            $ticket = $this->asOwnerJson($ctx, 'POST', '/api/v1/support/tickets', $body)->assertCreated()->json('data.ticket.id');
        }
        $this->flushHeaders();
        $this->assertDatabaseCount('support_tickets', 1);

        app(SupportTicketService::class)->reply(
            SupportTicket::query()->findOrFail($ticket),
            User::factory()->platformAdmin()->create(), 'Synthetic answer', false,
        );

        $id = $this->asOwnerJson($ctx, 'GET', '/api/v1/notifications')->assertOk()
            ->assertJsonPath('data.unread_count', 1)->assertJsonPath('data.notifications.0.type', 'support_reply')
            ->json('data.notifications.0.id');
        $this->asOwnerJson($other, 'GET', '/api/v1/notifications')->assertJsonPath('data.unread_count', 0);
        $this->asOwnerJson($other, 'POST', "/api/v1/notifications/{$id}/read")->assertNotFound();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/notifications/{$id}/read")->assertJsonPath('data.unread_count', 0);

        foreach (['/api/v1/notifications', '/api/v1/subscription/invoices', '/api/v1/subscription/usage', '/api/v1/support/tickets'] as $path) {
            $this->asDriverJson($ctx, 'GET', $path)->assertForbidden();
        }
    }
}
