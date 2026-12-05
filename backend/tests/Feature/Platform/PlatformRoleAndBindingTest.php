<?php

namespace Tests\Feature\Platform;

use App\Domain\SaaS\Models\SaasInvoice;
use App\Domain\SaaS\Models\SaasPaymentAttempt;
use App\Domain\SaaS\Models\SaasPlanChangeRequest;
use App\Domain\SaaS\Models\SaasSubscription;
use App\Domain\SaaS\Models\SaasSubscriptionEvent;
use App\Domain\SaaS\Services\SubscriptionLifecycleService;
use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Enums\PlatformRole;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\TenantContext;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Str;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\SaasTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * Admin C3.1: platform role authorization (D1), B1-S1 plan-change binding, B1-S2 invoice association.
 */
class PlatformRoleAndBindingTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use SaasTestHelpers;
    use TenantTestHelpers;

    public function test_every_platform_route_requires_the_role_middleware(): void
    {
        $platform = collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => str_starts_with($route->uri(), 'api/v1/platform/'));

        $this->assertNotEmpty($platform);
        foreach ($platform as $route) {
            $this->assertContains('platform.role', $route->gatherMiddleware(), $route->uri().' lacks platform.role');
        }
    }

    public function test_support_can_read_but_every_write_is_refused_without_side_effects(): void
    {
        $company = $this->seedOperationalFleet('R1')['company'];
        app(TenantContext::class)->clear();
        $this->loginAs(PlatformRole::Support);

        $this->getJson('/api/v1/platform/companies')->assertOk();
        $this->getJson('/api/v1/platform/companies/'.$company->id)->assertOk();
        $this->getJson('/api/v1/platform/audit-events')->assertOk();
        $this->getJson('/api/v1/platform/saas/companies/'.$company->id.'/billing')->assertOk();

        $writes = [
            ['/api/v1/platform/companies/'.$company->id.'/suspend', ['reason' => 'x']],
            ['/api/v1/platform/companies/'.$company->id.'/activate', []],
            ['/api/v1/platform/saas/companies/'.$company->id.'/enable-enforcement', []],
            ['/api/v1/platform/saas/features', ['code' => 'x.y', 'name' => 'X', 'availability' => 'planned']],
            ['/api/v1/platform/companies', ['company_name' => 'Nope']],
        ];
        foreach ($writes as [$uri, $body]) {
            $this->postJson($uri, $body)->assertForbidden()->assertJsonPath('error.code', 'platform_role_forbidden');
        }

        $company->refresh();
        $this->assertNotSame(CompanyStatus::Suspended, $company->status);
        $this->assertFalse((bool) $company->subscription_enforcement);
        $this->assertSame(0, Company::query()->where('name', 'Nope')->count());

        // Session and sign-out sit outside the platform group and stay available to support.
        $this->getJson('/api/v1/auth/platform/session')->assertOk()->assertJsonPath('data.user.platform_role', 'support');
        $this->postJson('/api/v1/auth/platform/logout')->assertOk();
    }

    public function test_super_admin_can_still_write(): void
    {
        $company = $this->seedOperationalFleet('R2')['company'];
        app(TenantContext::class)->clear();
        $this->loginAs(PlatformRole::SuperAdmin);

        $this->postJson('/api/v1/platform/companies/'.$company->id.'/suspend', ['reason' => 'audit'])->assertOk();
        $this->assertSame(CompanyStatus::Suspended, $company->refresh()->status);
    }

    public function test_platform_account_without_a_role_is_refused_reads_and_writes(): void
    {
        $user = User::factory()->platformAdmin()->create(['password' => Hash::make('Password1!')]);
        $user->forceFill(['platform_role' => null])->save();
        $this->postJson('/api/v1/auth/platform/login', ['login' => $user->email, 'password' => 'Password1!'])->assertOk();
        $this->passPlatformMfa($user);

        $this->getJson('/api/v1/platform/companies')->assertForbidden()->assertJsonPath('error.code', 'platform_role_missing');
    }

    public function test_plan_change_applies_only_for_its_own_company_without_tenant_context(): void
    {
        [$a, $requestA, $oldVersionA] = $this->companyWithPendingChange('B1A');
        [$b, $requestB, $oldVersionB] = $this->companyWithPendingChange('B1B');
        app(TenantContext::class)->clear();
        $this->loginAs(PlatformRole::SuperAdmin);

        // A's request through B's path: not found, and neither company changes.
        $this->postJson("/api/v1/platform/saas/companies/{$b->id}/plan-change-requests/{$requestA->id}/apply")
            ->assertNotFound()->assertJsonPath('error.code', 'plan_change_not_found');
        $this->assertSame('pending', $requestA->refresh()->status);
        $this->assertSame($oldVersionA, $this->currentSubscription($a)->saas_plan_version_id);
        $this->assertSame($oldVersionB, $this->currentSubscription($b)->saas_plan_version_id);

        // The replaced global route changes nothing.
        $this->postJson("/api/v1/platform/saas/plan-change-requests/{$requestA->id}/apply")
            ->assertStatus(410)->assertJsonPath('error.code', 'route_replaced');
        $this->assertSame('pending', $requestA->refresh()->status);

        // Correct company, clean platform session: applied once.
        $this->assertNull(app(TenantContext::class)->companyId());
        $this->postJson("/api/v1/platform/saas/companies/{$a->id}/plan-change-requests/{$requestA->id}/apply")->assertOk();
        $this->assertSame('applied', $requestA->refresh()->status);
        $this->assertNotSame($oldVersionA, $this->currentSubscription($a)->saas_plan_version_id);
        $this->assertSame($oldVersionB, $this->currentSubscription($b)->saas_plan_version_id);

        // Applying again is refused.
        $this->postJson("/api/v1/platform/saas/companies/{$a->id}/plan-change-requests/{$requestA->id}/apply")
            ->assertStatus(422)->assertJsonPath('error.code', 'subscription_plan_change_invalid');
        $this->assertSame(1, $this->appliedEvents($a));
        $this->assertSame('pending', $requestB->refresh()->status);
    }

    public function test_plan_change_for_a_superseded_subscription_is_refused(): void
    {
        [$company, $request, $oldVersion] = $this->companyWithPendingChange('B1C');
        $newer = $this->currentSubscription($company)->replicate();
        $newer->uuid = (string) Str::uuid();
        $newer->save();
        app(TenantContext::class)->clear();
        $this->loginAs(PlatformRole::SuperAdmin);

        $this->postJson("/api/v1/platform/saas/companies/{$company->id}/plan-change-requests/{$request->id}/apply")
            ->assertStatus(409)->assertJsonPath('error.code', 'subscription_changed');
        $this->assertSame('pending', $request->refresh()->status);
    }

    public function test_support_cannot_apply_a_plan_change(): void
    {
        [$company, $request] = $this->companyWithPendingChange('B1D');
        app(TenantContext::class)->clear();
        $this->loginAs(PlatformRole::Support);

        $this->postJson("/api/v1/platform/saas/companies/{$company->id}/plan-change-requests/{$request->id}/apply")
            ->assertForbidden()->assertJsonPath('error.code', 'platform_role_forbidden');
        $this->assertSame('pending', $request->refresh()->status);
    }

    public function test_billing_history_exposes_the_stored_invoice_association_per_company(): void
    {
        $a = $this->seedOperationalFleet('B2A')['company'];
        $b = $this->seedOperationalFleet('B2B')['company'];
        $paid = $this->invoice($a, 'INV-A-1');
        $this->invoice($a, 'INV-A-2');
        $linked = $this->payment($a, $paid->id, 'REF-LINKED');
        $unlinked = $this->payment($a, null, 'REF-UNLINKED');
        $foreign = $this->payment($b, $this->invoice($b, 'INV-B-1')->id, 'REF-B');
        app(TenantContext::class)->clear();
        $this->loginAs(PlatformRole::Support);

        $payments = collect($this->getJson("/api/v1/platform/saas/companies/{$a->id}/billing")->assertOk()->json('data.payments'))
            ->keyBy('id');

        $this->assertSame($paid->id, $payments[$linked->id]['saas_invoice_id']);
        $this->assertArrayHasKey('saas_invoice_id', $payments[$unlinked->id]);
        $this->assertNull($payments[$unlinked->id]['saas_invoice_id']);
        $this->assertFalse($payments->has($foreign->id));
        $this->assertSame('100.00', $payments[$linked->id]['amount']);
    }

    private function loginAs(PlatformRole $role): User
    {
        $user = User::factory()->platformAdmin()->create([
            'password' => Hash::make('Password1!'),
            'platform_role' => $role,
        ]);
        $this->postJson('/api/v1/auth/platform/login', ['login' => $user->email, 'password' => 'Password1!'])->assertOk();
        $this->passPlatformMfa($user);

        return $user;
    }

    /**
     * @return array{0: Company, 1: SaasPlanChangeRequest, 2: int}
     */
    private function companyWithPendingChange(string $prefix): array
    {
        $ctx = $this->seedOperationalFleet($prefix);
        $owner = $ctx['owner'];
        $lifecycle = app(SubscriptionLifecycleService::class);
        $seed = $this->seedSaasPlan($owner);
        $subscription = $this->seedPaidSubscription($ctx['company']->id, $seed['plan']->id, $owner);
        $target = $this->seedSaasPlan($owner, code: 'ENT', pricing: ['price_monthly' => '1999.00', 'price_yearly' => '19990.00', 'trial_enabled' => true, 'trial_days' => 14]);
        $request = $lifecycle->requestPlanChange($subscription, $target['plan']->id, $owner);

        return [$ctx['company'], $request, $seed['version_id']];
    }

    private function currentSubscription(Company $company): SaasSubscription
    {
        return SaasSubscription::query()->withoutGlobalScope('company')
            ->where('company_id', $company->id)->orderByDesc('id')->firstOrFail();
    }

    private function appliedEvents(Company $company): int
    {
        return SaasSubscriptionEvent::query()->withoutGlobalScope('company')
            ->where('company_id', $company->id)->where('event_type', 'plan_change.applied')->count();
    }

    private function invoice(Company $company, string $number): SaasInvoice
    {
        return SaasInvoice::query()->create([
            'company_id' => $company->id,
            'invoice_number' => $number,
            'currency' => 'INR',
            'subtotal' => '100.00',
            'tax_total' => '0.00',
            'total' => '100.00',
            'status' => 'issued',
            'issued_at' => now(),
            'due_at' => now()->addDays(7),
        ]);
    }

    private function payment(Company $company, ?int $invoiceId, string $reference): SaasPaymentAttempt
    {
        return SaasPaymentAttempt::query()->create([
            'company_id' => $company->id,
            'saas_invoice_id' => $invoiceId,
            'provider' => 'manual',
            'provider_reference' => $reference,
            'currency' => 'INR',
            'amount' => '100.00',
            'status' => 'verified',
        ]);
    }
}
