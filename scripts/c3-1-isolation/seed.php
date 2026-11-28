<?php

declare(strict_types=1);

/* Synthetic fixtures for C3.1 browser checks. Refuses a database that already holds users. */

use App\Domain\SaaS\Models\SaasInvoice;
use App\Domain\SaaS\Models\SaasPaymentAttempt;
use App\Domain\SaaS\Services\FeatureCatalogService;
use App\Domain\SaaS\Services\PlanService;
use App\Domain\SaaS\Services\SubscriptionLifecycleService;
use App\Domain\Tenancy\Enums\PlatformRole;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\TenantContext;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

require __DIR__.'/guard.php';

$app = c31_app();
$app->make(Kernel::class)->bootstrap();
c31_require_verified($app);

if (User::query()->exists()) {
    c31_fail('the disposable database is already seeded');
}
$password = c31_env('C31_PASSWORD');
if (strlen($password) < 12) {
    c31_fail('C31_PASSWORD is missing');
}

$operator = fn (string $name, string $email, PlatformRole $role) => User::factory()->platformAdmin()->create([
    'name' => $name, 'email' => $email, 'password' => Hash::make($password), 'platform_role' => $role,
]);
$admin = $operator('C31 Super Admin', 'c31-admin@transportpro.test', PlatformRole::SuperAdmin);
$operator('C31 Support', 'c31-support@transportpro.test', PlatformRole::Support);

app(FeatureCatalogService::class)->seedDefaults();
$plan = fn (string $code, string $name, string $monthly) => app(PlanService::class)->createPlan([
    'code' => $code,
    'name' => $name,
    'description' => 'Synthetic C3.1 plan',
    'version' => [
        'price_monthly' => $monthly, 'price_yearly' => '9990.00', 'trial_enabled' => true, 'trial_days' => 14,
        'limit_vehicles' => 10, 'limit_drivers' => 10, 'limit_users' => 15, 'limit_storage_bytes' => 100_000_000,
        'currency' => 'INR',
        'feature_codes' => ['vehicles.manage', 'drivers.manage', 'trips.manage', 'accounting.core', 'reports'],
    ],
], $admin);
$growth = $plan('C31_GROWTH', 'C31 Growth', '999.00');
$scale = $plan('C31_SCALE', 'C31 Scale', '2499.00');

$lifecycle = app(SubscriptionLifecycleService::class);
$tenant = app(TenantContext::class);
$ids = ['plans' => ['growth' => $growth->id, 'scale' => $scale->id]];

foreach (['a' => 'C31 Alpha Logistics', 'b' => 'C31 Beta Carriers', 'c' => 'C31 Gamma Transport'] as $key => $name) {
    $company = Company::factory()->create(['name' => $name, 'code' => 'C31_'.strtoupper($key)]);
    $owner = User::factory()->create(['name' => $name.' Owner']);
    $tenant->clear();
    $subscription = $lifecycle->startTrial($company->id, $growth->id, $owner);
    $request = $lifecycle->requestPlanChange($subscription, $scale->id, $owner);
    $ids[$key] = ['company' => $company->id, 'subscription' => $subscription->id, 'request' => $request->id];
    $tenant->clear();
}

// Company C: a newer subscription supersedes the one its pending request points at.
$current = App\Domain\SaaS\Models\SaasSubscription::query()->withoutGlobalScope('company')->findOrFail($ids['c']['subscription']);
$newer = $current->replicate();
$newer->uuid = (string) Str::uuid();
$newer->save();
$ids['c']['newer_subscription'] = $newer->id;

$invoice = fn (string $key, string $number, string $total, string $status) => SaasInvoice::query()->create([
    'company_id' => $ids[$key]['company'], 'invoice_number' => $number, 'currency' => 'INR',
    'subtotal' => $total, 'tax_total' => '0.00', 'total' => $total, 'status' => $status,
    'issued_at' => now(), 'due_at' => now()->addDays(7),
])->id;
$payment = fn (string $key, ?int $invoiceId, string $reference, string $amount, string $status) => SaasPaymentAttempt::query()->create([
    'company_id' => $ids[$key]['company'], 'saas_invoice_id' => $invoiceId, 'provider' => 'manual',
    'provider_reference' => $reference, 'currency' => 'INR', 'amount' => $amount, 'status' => $status,
])->id;

$paid = $invoice('a', 'C31-A-0001', '999.00', 'paid');
$open = $invoice('a', 'C31-A-0002', '2499.00', 'issued');
$foreignInvoice = $invoice('b', 'C31-B-0001', '999.00', 'paid');
$ids['a']['invoice_paid'] = $paid;
$ids['a']['invoice_open'] = $open;
$ids['a']['payment_linked'] = $payment('a', $paid, 'C31-REF-LINKED', '999.00', 'verified');
// Newest attempt for company A is unlinked: a client that takes "the first payment" would misattribute it.
$ids['a']['payment_unlinked'] = $payment('a', null, 'C31-REF-UNLINKED', '500.00', 'pending');
$ids['b']['invoice_paid'] = $foreignInvoice;
$ids['b']['payment_linked'] = $payment('b', $foreignInvoice, 'C31-REF-BETA', '999.00', 'verified');
$tenant->clear();

echo json_encode($ids).PHP_EOL;
