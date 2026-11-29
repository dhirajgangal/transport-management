<?php

namespace Tests\Feature\Platform;

use App\Domain\SaaS\Models\SaasPaymentAttempt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SaasTestHelpers;
use Tests\TestCase;

class PlatformSaasWorkflowTest extends TestCase
{
    use RefreshDatabase;
    use SaasTestHelpers;

    public function test_platform_can_edit_a_company_and_run_subscription_billing(): void
    {
        $this->loginPlatformAdmin();

        $company = $this->postJson('/api/v1/platform/companies', [
            'company_name' => 'Workflow Haulage',
            'legal_name' => 'Workflow Haulage LLP',
            'locale' => 'gu',
            'company_code' => 'WF_HAUL',
            'owner_name' => 'Workflow Owner',
            'owner_email' => 'workflow.owner@transportpro.test',
            'owner_mobile' => '9000004101',
            'password' => 'Password1!',
        ])->assertCreated()->assertJsonPath('data.company.legal_name', 'Workflow Haulage LLP')
            ->assertJsonPath('data.company.locale', 'gu')
            ->json('data.company');

        $this->patchJson('/api/v1/platform/companies/'.$company['id'], [
            'name' => 'Workflow Haulage Edited',
            'city' => 'Ahmedabad',
        ])->assertOk()->assertJsonPath('data.company.name', 'Workflow Haulage Edited');

        $trialPlan = $this->postJson('/api/v1/platform/saas/plans', [
            'code' => 'WF_TRIAL',
            'name' => 'Workflow trial',
            'version' => [
                'price_monthly' => '499.00',
                'price_yearly' => '4990.00',
                'trial_enabled' => true,
                'trial_days' => 7,
                'limit_vehicles' => 5,
                'feature_codes' => ['vehicles.manage'],
            ],
        ])->assertCreated()->json('data.plan');

        $trial = $this->postJson('/api/v1/platform/saas/companies/'.$company['id'].'/trial', [
            'plan_id' => $trialPlan['id'],
        ])->assertCreated()->json('data.subscription');
        $this->assertSame('trial_active', $trial['status']);

        $this->postJson('/api/v1/platform/saas/subscriptions/'.$trial['id'].'/cancel', [
            'reason' => 'test',
        ])->assertOk()->assertJsonPath('data.subscription.status', 'cancelled');

        $paid = $this->postJson('/api/v1/platform/saas/plans', [
            'code' => 'WF_PAID',
            'name' => 'Workflow paid',
            'version' => [
                'price_monthly' => '999.00',
                'price_yearly' => '9990.00',
                'trial_enabled' => false,
                'limit_vehicles' => 10,
                'feature_codes' => ['vehicles.manage'],
            ],
        ])->assertCreated()->json('data.plan');

        $lower = $this->postJson('/api/v1/platform/saas/plans', [
            'code' => 'WF_LOW',
            'name' => 'Workflow lower',
            'version' => [
                'price_monthly' => '199.00',
                'price_yearly' => '1990.00',
                'trial_enabled' => false,
                'limit_vehicles' => 2,
                'feature_codes' => ['vehicles.manage'],
            ],
        ])->assertCreated()->json('data.plan');

        $pending = $this->postJson('/api/v1/platform/saas/companies/'.$company['id'].'/assign', [
            'plan_id' => $paid['id'],
            'billing_interval' => 'monthly',
        ])->assertCreated()->json('data.subscription');
        $this->assertSame('pending_payment', $pending['status']);

        $invoice = $this->postJson('/api/v1/platform/saas/subscriptions/'.$pending['id'].'/invoices')
            ->assertCreated()
            ->json('data.invoice');

        $this->postJson('/api/v1/platform/saas/invoices/'.$invoice['id'].'/manual-payment', [
            'reference' => 'CASH-1',
        ])->assertOk()->assertJsonPath('data.payment.provider', 'manual');

        $this->postJson('/api/v1/platform/saas/invoices/'.$invoice['id'].'/manual-payment', [
            'reference' => 'CASH-2',
        ])->assertStatus(422)->assertJsonPath('error.code', 'saas_invoice_already_paid');

        $this->getJson('/api/v1/platform/saas/companies/'.$company['id'].'/subscription')
            ->assertOk()
            ->assertJsonPath('data.subscription.status', 'active');

        $this->postJson('/api/v1/platform/saas/subscriptions/'.$pending['id'].'/renew')
            ->assertOk()
            ->assertJsonPath('data.subscription.status', 'active');

        $this->postJson('/api/v1/platform/saas/companies/'.$company['id'].'/plan-change-requests', [
            'plan_id' => $trialPlan['id'],
            'change_type' => 'upgrade',
        ])->assertStatus(422)->assertJsonPath('error.code', 'plan_change_direction_mismatch');

        $higher = $this->postJson('/api/v1/platform/saas/plans', [
            'code' => 'WF_HIGH',
            'name' => 'Workflow higher',
            'version' => [
                'price_monthly' => '1499.00',
                'price_yearly' => '14990.00',
                'trial_enabled' => false,
                'limit_vehicles' => 12,
                'feature_codes' => ['vehicles.manage'],
            ],
        ])->assertCreated()->json('data.plan');

        $upgrade = $this->postJson('/api/v1/platform/saas/companies/'.$company['id'].'/plan-change-requests', [
            'plan_id' => $higher['id'],
            'change_type' => 'upgrade',
        ])->assertCreated()->json('data.plan_change_request');

        $this->postJson('/api/v1/platform/saas/companies/'.$company['id'].'/plan-change-requests/'.$upgrade['id'].'/apply')
            ->assertOk();

        $downgrade = $this->postJson('/api/v1/platform/saas/companies/'.$company['id'].'/plan-change-requests', [
            'plan_id' => $lower['id'],
            'change_type' => 'downgrade',
        ])->assertCreated()->json('data.plan_change_request');

        $this->postJson('/api/v1/platform/saas/companies/'.$company['id'].'/plan-change-requests/'.$downgrade['id'].'/apply')
            ->assertOk()
            ->assertJsonPath('data.subscription.saas_plan_id', $lower['id']);

        $token = $this->postJson('/api/v1/auth/mobile/login', [
            'login' => 'workflow.owner@transportpro.test',
            'password' => 'Password1!',
            'device_name' => 'phpunit',
        ])->assertOk()->json('data.token');

        $this->flushSession();
        $this->postJson('/api/v1/vehicles', [], [
            'Authorization' => 'Bearer '.$token,
            'X-Company-Id' => (string) $company['id'],
        ])->assertStatus(422);

        $this->loginPlatformAdmin();
        $activeId = $this->getJson('/api/v1/platform/saas/companies/'.$company['id'].'/subscription')
            ->json('data.subscription.id');

        $this->postJson('/api/v1/platform/saas/subscriptions/'.$activeId.'/cancel', [
            'reason' => 'entitlement',
        ])->assertOk();

        $this->flushSession();
        $this->postJson('/api/v1/vehicles', [], [
            'Authorization' => 'Bearer '.$token,
            'X-Company-Id' => (string) $company['id'],
        ])->assertForbidden()
            ->assertJsonPath('error.code', 'subscription_cancelled');
    }

    public function test_company_directory_filters_and_stores_contact(): void
    {
        $this->loginPlatformAdmin();

        $this->postJson('/api/v1/platform/companies', [
            'company_name' => 'Filter Haulage',
            'legal_name' => 'Filter Haulage LLP',
            'company_code' => 'WF_FIND',
            'owner_name' => 'Filter Owner',
            'owner_email' => 'filter.owner@transportpro.test',
            'owner_mobile' => '9000004309',
            'password' => 'Password1!',
            'contact_email' => 'desk@transportpro.test',
            'contact_mobile' => '9000004310',
        ])->assertCreated()
            ->assertJsonPath('data.company.contact_email', 'desk@transportpro.test')
            ->assertJsonPath('data.company.contact_mobile', '9000004310')
            ->assertJsonPath('data.company.status', 'trial');

        $this->getJson('/api/v1/platform/companies?search=desk@transportpro.test&status=trial')
            ->assertOk()
            ->assertJsonPath('data.companies.0.code', 'WF_FIND')
            ->assertJsonPath('meta.total', 1);

        $this->getJson('/api/v1/platform/companies?search=WF_FIND&status=active')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_platform_invoice_directory_blocks_overpayment_and_downloads_pdf(): void
    {
        $this->loginPlatformAdmin();
        $company = $this->postJson('/api/v1/platform/companies', [
            'company_name' => 'Directory Haulage',
            'company_code' => 'WF_BILL',
            'owner_name' => 'Directory Owner',
            'owner_email' => 'directory.owner@transportpro.test',
            'owner_mobile' => '9000004411',
            'password' => 'Password1!',
        ])->assertCreated()->json('data.company');
        $plan = $this->postJson('/api/v1/platform/saas/plans', [
            'code' => 'WF_BILL',
            'name' => 'Directory plan',
            'version' => [
                'price_monthly' => '999.00',
                'price_yearly' => '9990.00',
                'trial_enabled' => false,
                'limit_vehicles' => 3,
                'feature_codes' => ['vehicles.manage'],
            ],
        ])->assertCreated()->json('data.plan');
        $subscription = $this->postJson('/api/v1/platform/saas/companies/'.$company['id'].'/assign', [
            'plan_id' => $plan['id'],
            'billing_interval' => 'monthly',
        ])->assertCreated()->json('data.subscription');
        $held = $this->postJson('/api/v1/platform/saas/subscriptions/'.$subscription['id'].'/invoices')
            ->assertCreated()
            ->json('data.invoice');
        SaasPaymentAttempt::query()->create([
            'company_id' => $company['id'],
            'saas_subscription_id' => $subscription['id'],
            'saas_invoice_id' => $held['id'],
            'provider' => 'manual',
            'provider_reference' => 'HOLD-1',
            'currency' => 'INR',
            'amount' => '999.00',
            'status' => 'pending',
        ]);
        $this->postJson('/api/v1/platform/saas/invoices/'.$held['id'].'/manual-payment', [
            'reference' => 'CASH-HELD',
            'amount' => '1.00',
        ])->assertStatus(422)->assertJsonPath('error.code', 'saas_invoice_already_paid');

        $second = $this->postJson('/api/v1/platform/companies', [
            'company_name' => 'Paid Haulage',
            'company_code' => 'WF_PAID2',
            'owner_name' => 'Paid Owner',
            'owner_email' => 'paid.owner@transportpro.test',
            'owner_mobile' => '9000004412',
            'password' => 'Password1!',
        ])->assertCreated()->json('data.company');
        $paidSubscription = $this->postJson('/api/v1/platform/saas/companies/'.$second['id'].'/assign', [
            'plan_id' => $plan['id'],
            'billing_interval' => 'monthly',
        ])->assertCreated()->json('data.subscription');
        $invoice = $this->postJson('/api/v1/platform/saas/subscriptions/'.$paidSubscription['id'].'/invoices')
            ->assertCreated()
            ->json('data.invoice');
        $this->postJson('/api/v1/platform/saas/invoices/'.$invoice['id'].'/manual-payment', [
            'reference' => 'CASH-FULL',
            'amount' => '1.00',
        ])->assertOk();
        $this->assertDatabaseHas('saas_payment_attempts', [
            'saas_invoice_id' => $invoice['id'],
            'amount' => '999.00',
            'status' => 'succeeded',
        ]);

        $this->getJson('/api/v1/platform/saas/invoices?search='.$invoice['invoice_number'])
            ->assertOk()
            ->assertJsonPath('data.invoices.0.invoice_number', $invoice['invoice_number'])
            ->assertJsonPath('data.invoices.0.outstanding', '0.00')
            ->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/platform/saas/invoices')
            ->assertOk()
            ->assertJsonPath('data.summary.outstanding.0.currency', 'INR')
            ->assertJsonPath('data.summary.outstanding.0.amount', '999.00')
            ->assertJsonPath('data.summary.paid.0.amount', '999.00')
            ->assertJsonPath('data.summary.pending.0.amount', '999.00');
        $this->getJson('/api/v1/platform/saas/payments?search=CASH-FULL')
            ->assertOk()
            ->assertJsonPath('data.payments.0.invoice_number', $invoice['invoice_number'])
            ->assertJsonPath('data.payments.0.amount', '999.00')
            ->assertJsonMissingPath('data.payments.0.verified_payload');

        $pdf = $this->get('/api/v1/platform/saas/invoices/'.$invoice['id'].'/pdf');
        $pdf->assertOk();
        $pdf->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }
}
