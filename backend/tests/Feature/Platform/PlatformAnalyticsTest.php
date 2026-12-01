<?php

namespace Tests\Feature\Platform;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\SaaS\Enums\SubscriptionStatus;
use App\Domain\SaaS\Models\SaasInvoice;
use App\Domain\SaaS\Models\SaasPaymentAttempt;
use App\Domain\SaaS\Models\SaasSubscription;
use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Models\AuditEvent;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\SaasTestHelpers;
use Tests\TestCase;

class PlatformAnalyticsTest extends TestCase
{
    use RefreshDatabase;
    use SaasTestHelpers;

    public function test_dashboard_directory_summaries_and_audit_detail_use_stored_rows(): void
    {
        $this->getJson('/api/v1/platform/dashboard')->assertUnauthorized();

        $admin = $this->loginPlatformAdmin();
        $owner = User::factory()->create();
        $seed = $this->seedSaasPlan($admin);
        $plan = $seed['plan'];
        $versionId = $seed['version_id'];

        $yearly = Company::factory()->create(['name' => 'Yearly Haul', 'status' => CompanyStatus::Active]);
        $monthly = Company::factory()->create(['name' => 'Monthly Haul', 'status' => CompanyStatus::Active]);
        $trial = Company::factory()->create(['name' => 'Trial Haul', 'status' => CompanyStatus::Trial]);
        $paused = Company::factory()->create(['name' => 'Paused Haul', 'status' => CompanyStatus::Active]);
        $empty = Company::factory()->create(['name' => 'Empty Haul', 'status' => CompanyStatus::Suspended]);
        $dollar = Company::factory()->create(['name' => 'Dollar Haul', 'status' => CompanyStatus::Active]);

        $this->subscription($yearly, $plan->id, $versionId, SubscriptionStatus::Active, 'yearly', '1200.00', 'INR', now()->addDays(10));
        $this->subscription($monthly, $plan->id, $versionId, SubscriptionStatus::Active, 'monthly', '499.50', 'INR', now()->addDays(40));
        $this->subscription($trial, $plan->id, $versionId, SubscriptionStatus::TrialActive, 'monthly', '499.50', 'INR', null, now()->addDays(5));
        $this->subscription($paused, $plan->id, $versionId, SubscriptionStatus::Suspended, 'monthly', '499.50', 'INR', now()->addDays(3));
        $this->subscription($dollar, $plan->id, $versionId, SubscriptionStatus::Active, 'monthly', '10.00', 'USD', now()->addDays(12));

        CompanyMembership::factory()->create(['company_id' => $yearly->id, 'user_id' => $owner->id]);
        Vehicle::factory()->create(['company_id' => $yearly->id]);

        SaasInvoice::query()->create([
            'company_id' => $yearly->id,
            'invoice_number' => 'INV-ISSUED',
            'currency' => 'INR',
            'subtotal' => '80.00',
            'tax_total' => '0.00',
            'total' => '80.00',
            'status' => 'issued',
        ]);
        SaasInvoice::query()->create([
            'company_id' => $yearly->id,
            'invoice_number' => 'INV-DRAFT',
            'currency' => 'INR',
            'subtotal' => '3.00',
            'tax_total' => '0.00',
            'total' => '3.00',
            'status' => 'draft',
        ]);
        SaasPaymentAttempt::query()->create([
            'company_id' => $yearly->id,
            'provider' => 'test',
            'provider_reference' => 'synthetic-1',
            'currency' => 'INR',
            'amount' => '50.00',
            'status' => 'verified',
            'request_payload' => ['webhook_secret' => 'super-secret-value'],
            'verified_payload' => ['token' => 'super-secret-value'],
        ]);
        SaasPaymentAttempt::query()->create([
            'company_id' => $yearly->id,
            'provider' => 'manual',
            'provider_reference' => 'real-1',
            'currency' => 'INR',
            'amount' => '25.00',
            'status' => 'verified',
        ]);
        SaasPaymentAttempt::query()->create([
            'company_id' => $yearly->id,
            'provider' => 'manual',
            'provider_reference' => 'real-failed',
            'currency' => 'INR',
            'amount' => '5.00',
            'status' => 'failed',
        ]);

        $event = AuditEvent::query()->create([
            'actor_user_id' => $admin->id,
            'company_id' => $yearly->id,
            'action' => 'platform.subscription.viewed',
            'meta' => ['password' => 'super-secret-value', 'note' => 'kept'],
            'ip_address' => '203.0.113.10',
        ]);

        $dashboard = $this->getJson('/api/v1/platform/dashboard')->assertOk();
        $inr = collect($dashboard->json('data.revenue.contracted_mrr'))->firstWhere('currency', 'INR');
        $usd = collect($dashboard->json('data.revenue.contracted_mrr'))->firstWhere('currency', 'USD');
        $this->assertSame('599.50', $inr['amount']);
        $this->assertSame('10.00', $usd['amount']);
        $verified = collect($dashboard->json('data.revenue.verified_payments'))->firstWhere('currency', 'INR');
        $synthetic = collect($dashboard->json('data.revenue.synthetic_payments'))->firstWhere('currency', 'INR');
        $this->assertSame('25.00', $verified['amount']);
        $this->assertSame('50.00', $synthetic['amount']);
        $this->assertSame('80.00', collect($dashboard->json('data.revenue.outstanding_invoices'))->firstWhere('currency', 'INR')['amount']);
        $this->assertSame('83.00', collect($dashboard->json('data.revenue.pending_invoices'))->firstWhere('currency', 'INR')['amount']);
        $this->assertSame(1, $dashboard->json('data.subscriptions.trial'));
        $this->assertSame(1, $dashboard->json('data.subscriptions.suspended'));
        $this->assertSame(1, $dashboard->json('data.subscriptions.none'));
        $this->assertSame(3, $dashboard->json('data.subscriptions.active'));
        $this->assertFalse($dashboard->json('data.automatic_renewals.available'));
        $this->assertFalse($dashboard->json('data.runtime.live_gateway_enabled'));
        $kinds = collect($dashboard->json('data.upcoming_period_expirations.rows'))->pluck('kind')->all();
        $this->assertContains('period_expiry', $kinds);
        $this->assertContains('trial_expiry', $kinds);
        $this->assertTrue(collect($dashboard->json('data.upcoming_period_expirations.rows'))->every(fn (array $row): bool => $row['automatic_renewal'] === false));
        $this->assertStringNotContainsString('super-secret-value', (string) $dashboard->getContent());

        $this->getJson('/api/v1/platform/dashboard?from=2026-12-01&to=2026-01-01')->assertUnprocessable();

        $directory = $this->getJson('/api/v1/platform/saas/subscriptions?per_page=1&page=1')->assertOk();
        $this->assertSame(1, count($directory->json('data.subscriptions')));
        $this->assertSame(6, $directory->json('meta.total'));
        $this->assertSame(3, $directory->json('data.counts.active'));
        $found = $this->getJson('/api/v1/platform/saas/subscriptions?search=Yearly%20Haul')->assertOk();
        $this->assertSame('Yearly Haul', $found->json('data.subscriptions.0.company_name'));
        $this->assertSame('yearly', $found->json('data.subscriptions.0.billing_interval'));
        $this->assertFalse($found->json('data.subscriptions.0.renewal_available'));
        $activeOnly = $this->getJson('/api/v1/platform/saas/subscriptions?status=active&per_page=100')->assertOk();
        $this->assertCount(3, $activeOnly->json('data.subscriptions'));

        $summary = $this->getJson('/api/v1/platform/saas/company-summaries?company_ids[]='.$yearly->id.'&company_ids[]='.$empty->id)->assertOk();
        $yearlySummary = collect($summary->json('data.summaries'))->firstWhere('company_id', $yearly->id);
        $emptySummary = collect($summary->json('data.summaries'))->firstWhere('company_id', $empty->id);
        $this->assertSame(1, $yearlySummary['member_count']);
        $this->assertSame(1, $yearlySummary['vehicle_count']);
        $this->assertSame('active', $yearlySummary['subscription_status']);
        $this->assertNull($emptySummary['subscription_status']);
        $this->assertSame(0, $emptySummary['member_count']);

        $plans = $this->getJson('/api/v1/platform/saas/plans')->assertOk();
        $listed = collect($plans->json('data.plans'))->firstWhere('id', $plan->id);
        $this->assertSame(5, $listed['subscriber_count']);

        $counts = $this->getJson('/api/v1/platform/company-status-counts')->assertOk();
        $this->assertSame(1, $counts->json('data.companies.suspended'));
        $this->assertSame(1, $counts->json('data.companies.trial'));
        $this->assertSame(4, $counts->json('data.companies.active'));

        $billing = $this->getJson('/api/v1/platform/saas/companies/'.$yearly->id.'/billing')->assertOk();
        $this->assertStringNotContainsString('super-secret-value', (string) $billing->getContent());
        $this->assertStringNotContainsString('request_payload', (string) $billing->getContent());
        $verifiedPayment = collect($billing->json('data.payments'))->first(fn (array $row): bool => $row['provider'] === 'manual' && $row['status'] === 'verified');
        $this->assertSame('25.00', $verifiedPayment['amount']);

        $detail = $this->getJson('/api/v1/platform/audit-events/'.$event->id)->assertOk();
        $this->assertSame('[redacted]', $detail->json('data.audit_event.meta.password'));
        $this->assertSame('kept', $detail->json('data.audit_event.meta.note'));
        $this->assertStringNotContainsString('super-secret-value', (string) $detail->getContent());
        $this->assertArrayNotHasKey('ip_address', $detail->json('data.audit_event'));
        $stored = AuditEvent::query()->findOrFail($event->id);
        $this->assertSame('super-secret-value', $stored->meta['password']);

        $this->postJson('/api/v1/auth/platform/logout')->assertOk();
        $this->actingAs($owner);
        $this->getJson('/api/v1/platform/dashboard')->assertForbidden();
    }

    public function test_dashboard_reports_filter_by_date_and_invoice_pdf_keeps_plan_snapshot(): void
    {
        $admin = $this->loginPlatformAdmin();
        $original = $this->seedSaasPlan($admin, 'SNAP');
        $replacement = $this->seedSaasPlan($admin, 'NOW');
        $company = Company::factory()->create(['name' => 'Snapshot Haul', 'status' => CompanyStatus::Active]);
        $subscription = SaasSubscription::query()->create([
            'company_id' => $company->id,
            'saas_plan_id' => $replacement['plan']->id,
            'saas_plan_version_id' => $replacement['version_id'],
            'status' => SubscriptionStatus::Active,
            'billing_interval' => 'monthly',
            'currency' => 'INR',
            'price_snapshot' => '10.00',
            'started_at' => now(),
        ]);
        $invoice = SaasInvoice::query()->create([
            'company_id' => $company->id,
            'saas_subscription_id' => $subscription->id,
            'invoice_number' => 'INV-SNAP',
            'currency' => 'INR',
            'subtotal' => '100.00',
            'tax_total' => '0.00',
            'total' => '100.00',
            'status' => 'paid',
            'paid_at' => now(),
            'price_snapshot' => [
                'amount' => '100.00',
                'currency' => 'INR',
                'billing_interval' => 'yearly',
                'plan_version_id' => $original['version_id'],
            ],
        ]);

        $dashboard = $this->getJson('/api/v1/platform/dashboard?from=2020-01-01&to=2020-01-31')->assertOk();
        $this->assertSame(0, $dashboard->json('data.company_growth.points.0.count'));
        $this->assertSame([], $dashboard->json('data.revenue.paid_by_month.points.0.amounts'));
        $current = $this->getJson('/api/v1/platform/dashboard')->assertOk();
        $this->assertGreaterThan(0, collect($current->json('data.company_growth.points'))->sum('count'));
        $this->assertSame('100.00', collect($current->json('data.revenue.paid_by_month.points'))->flatMap(fn (array $point) => $point['amounts'])->firstWhere('currency', 'INR')['amount']);
        $plan = collect($current->json('data.plans'))->firstWhere('plan_id', $replacement['plan']->id);
        $this->assertSame(1, $plan['active']);

        $pdf = $this->get('/api/v1/platform/saas/invoices/'.$invoice->id.'/pdf')->assertOk();
        $pdf->assertHeader('content-type', 'application/pdf');
        $text = $this->pdfPageText($pdf->getContent());
        $this->assertStringContainsString('Test SNAP', $text);
        $this->assertStringNotContainsString('Test NOW', $text);
        $this->assertStringContainsString('yearly', $text);
    }

    private function pdfPageText(string $pdf): string
    {
        $start = strpos($pdf, "stream\n");
        $end = strpos($pdf, 'endstream', (int) $start);
        $raw = substr($pdf, (int) $start + 7, (int) $end - ((int) $start + 7));
        $text = gzuncompress(rtrim($raw, "\r\n"));

        return str_replace("\0", '', $text === false ? '' : $text);
    }

    private function subscription(
        Company $company,
        int $planId,
        int $versionId,
        SubscriptionStatus $status,
        string $interval,
        string $price,
        string $currency,
        ?Carbon $periodEnd,
        ?Carbon $trialEnd = null,
    ): void {
        SaasSubscription::query()->create([
            'company_id' => $company->id,
            'saas_plan_id' => $planId,
            'saas_plan_version_id' => $versionId,
            'status' => $status,
            'billing_interval' => $interval,
            'currency' => $currency,
            'price_snapshot' => $price,
            'started_at' => now(),
            'current_period_start' => now()->subDay(),
            'current_period_end' => $periodEnd,
            'trial_ends_at' => $trialEnd,
        ]);
    }
}
