<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\SaaS\Enums\BillingInterval;
use App\Domain\SaaS\Enums\SubscriptionStatus;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\SaaS\Models\SaasInvoice;
use App\Domain\SaaS\Models\SaasPaymentAttempt;
use App\Domain\SaaS\Models\SaasPlan;
use App\Domain\SaaS\Models\SaasSubscription;
use App\Domain\SaaS\Models\SaasSubscriptionEvent;
use App\Domain\SaaS\Services\BillingService;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\SaaS\Services\FeatureCatalogService;
use App\Domain\SaaS\Services\PlanService;
use App\Domain\SaaS\Services\PlatformAnalyticsService;
use App\Domain\SaaS\Services\SubscriptionLifecycleService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SaasPlatformController extends Controller
{
    public function __construct(
        private readonly FeatureCatalogService $features,
        private readonly PlanService $plans,
        private readonly SubscriptionLifecycleService $lifecycle,
        private readonly BillingService $billing,
        private readonly EntitlementService $entitlements,
        private readonly PlatformAnalyticsService $analytics,
    ) {}

    public function features(): JsonResponse
    {
        $this->features->seedDefaults();

        return ApiResponse::success(['features' => $this->features->list()]);
    }

    public function upsertFeature(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:500'],
            'module_group' => ['nullable', 'string', 'max:64'],
            'availability' => ['required', 'string', 'in:planned,implemented,available'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer'],
        ]);
        try {
            $feature = $this->features->upsert($data, $request->user());
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return ApiResponse::success(['feature' => [
            'code' => $feature->code,
            'name' => $feature->name,
            'availability' => $feature->availability->value,
        ]], status: 201);
    }

    public function plans(): JsonResponse
    {
        $rows = SaasPlan::query()
            ->with([
                'currentVersion',
                'versions' => fn ($query) => $query->orderBy('version_number'),
            ])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        $counts = $this->analytics->planSubscriberCounts();
        foreach ($rows as $row) {
            $row->setAttribute('subscriber_count', $counts[$row->id] ?? 0);
        }

        return ApiResponse::success(['plans' => $rows]);
    }

    public function storePlan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string'],
            'sort_order' => ['nullable', 'integer'],
            'version' => ['nullable', 'array'],
            'version.currency' => ['nullable', 'string', 'size:3'],
            'version.price_monthly' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'version.price_yearly' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'version.trial_enabled' => ['nullable', 'boolean'],
            'version.trial_days' => ['nullable', 'integer', 'min:1'],
            'version.limit_vehicles' => ['nullable', 'integer', 'min:0'],
            'version.limit_drivers' => ['nullable', 'integer', 'min:0'],
            'version.limit_users' => ['nullable', 'integer', 'min:0'],
            'version.limit_storage_bytes' => ['nullable', 'integer', 'min:0'],
            'version.feature_codes' => ['nullable', 'array'],
            'version.feature_codes.*' => ['string'],
        ]);
        $data['code'] = strtoupper((string) $data['code']);
        if (SaasPlan::query()->where('code', $data['code'])->exists()) {
            throw ValidationException::withMessages([
                'code' => ['The code has already been taken.'],
            ]);
        }
        $this->features->seedDefaults();
        try {
            $plan = $this->plans->createPlan($data, $request->user());
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return ApiResponse::success(['plan' => $plan->load([
            'currentVersion',
            'versions' => fn ($query) => $query->orderBy('version_number'),
        ])], status: 201);
    }

    public function updatePlan(Request $request, int $plan): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'string', 'in:active,archived'],
            'sort_order' => ['nullable', 'integer'],
        ]);
        $row = SaasPlan::query()->whereKey($plan)->firstOrFail();
        $row = $this->plans->updatePlan($row, $data, $request->user());

        return ApiResponse::success(['plan' => $row->load([
            'versions' => fn ($query) => $query->orderBy('version_number'),
        ])]);
    }

    public function storePlanVersion(Request $request, int $plan): JsonResponse
    {
        $data = $request->validate([
            'currency' => ['nullable', 'string', 'size:3'],
            'price_monthly' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'price_yearly' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'trial_enabled' => ['nullable', 'boolean'],
            'trial_days' => ['nullable', 'integer', 'min:1'],
            'limit_vehicles' => ['nullable', 'integer', 'min:0'],
            'limit_drivers' => ['nullable', 'integer', 'min:0'],
            'limit_users' => ['nullable', 'integer', 'min:0'],
            'limit_storage_bytes' => ['nullable', 'integer', 'min:0'],
            'feature_codes' => ['nullable', 'array'],
            'feature_codes.*' => ['string'],
        ]);
        $this->features->seedDefaults();
        $row = SaasPlan::query()->whereKey($plan)->firstOrFail();
        try {
            $version = $this->plans->createVersion($row, $data, $request->user());
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return ApiResponse::success(['plan_version' => $version], status: 201);
    }

    public function companySubscription(int $company): JsonResponse
    {
        $companyRow = Company::query()->whereKey($company)->firstOrFail();
        $sub = SaasSubscription::query()
            ->withoutGlobalScope('company')
            ->where('company_id', $company)
            ->with(['plan', 'planVersion'])
            ->orderByDesc('id')
            ->first();

        return ApiResponse::success([
            'company' => [
                'id' => $companyRow->id,
                'subscription_enforcement' => $companyRow->subscription_enforcement,
                'subscription_onboarded_at' => $companyRow->subscription_onboarded_at?->toIso8601String(),
            ],
            'subscription' => $sub,
            'access_type' => $sub?->accessType() ?? 'none',
            'entitlements' => $this->entitlements->snapshot($company)->toArray(),
        ]);
    }

    public function companyUsage(int $company): JsonResponse
    {
        $snap = $this->entitlements->snapshot($company);

        return ApiResponse::success([
            'usage' => $snap->usage,
            'limits' => $snap->limits,
        ]);
    }

    public function enableEnforcement(Request $request, int $company): JsonResponse
    {
        $row = Company::query()->whereKey($company)->firstOrFail();
        $row = $this->lifecycle->enableEnforcement($row, $request->user());

        return ApiResponse::success(['company' => [
            'id' => $row->id,
            'subscription_enforcement' => $row->subscription_enforcement,
        ]]);
    }

    public function startTrial(Request $request, int $company): JsonResponse
    {
        $data = $request->validate([
            'plan_id' => ['required', 'integer'],
            'trial_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);
        try {
            $sub = $this->withCompany($company, fn () => $this->lifecycle->startTrial($company, (int) $data['plan_id'], $request->user(), $data));
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return ApiResponse::success(['subscription' => $sub], status: 201);
    }

    public function assign(Request $request, int $company): JsonResponse
    {
        $data = $request->validate([
            'plan_id' => ['required', 'integer'],
            'billing_interval' => ['required', 'in:monthly,yearly'],
        ]);
        try {
            $sub = $this->withCompany($company, fn () => $this->lifecycle->beginCheckout(
                $company,
                (int) $data['plan_id'],
                BillingInterval::from($data['billing_interval']),
                $request->user(),
            ));
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return ApiResponse::success(['subscription' => $sub], status: 201);
    }

    public function cancel(Request $request, int $subscription): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $sub = $this->subscription($subscription);
        try {
            $sub = $this->withCompany($sub->company_id, fn () => $this->lifecycle->cancel($sub, $request->user(), $data['reason'] ?? null));
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return ApiResponse::success(['subscription' => $sub]);
    }

    public function renew(Request $request, int $subscription): JsonResponse
    {
        $sub = $this->subscription($subscription);
        try {
            $sub = $this->withCompany($sub->company_id, fn () => $this->lifecycle->renew($sub, $request->user()));
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return ApiResponse::success(['subscription' => $sub]);
    }

    public function requestPlanChange(Request $request, int $company): JsonResponse
    {
        $data = $request->validate([
            'plan_id' => ['required', 'integer'],
            'change_type' => ['required', 'string', 'in:upgrade,downgrade'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $sub = SaasSubscription::query()->withoutGlobalScope('company')
            ->where('company_id', $company)
            ->whereIn('status', ['trial_active', 'active', 'past_due'])
            ->first();
        if ($sub === null) {
            return ApiResponse::error('subscription_missing', 'No open subscription.', 404);
        }
        try {
            $change = $this->withCompany($sub->company_id, fn () => $this->lifecycle->requestPlanChange($sub, (int) $data['plan_id'], $request->user(), $data));
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return ApiResponse::success(['plan_change_request' => ['id' => $change->id, 'status' => $change->status, 'change_type' => $change->change_type]], status: 201);
    }

    public function issueInvoice(Request $request, int $subscription): JsonResponse
    {
        $sub = $this->subscription($subscription);
        try {
            $invoice = $this->withCompany($sub->company_id, fn () => $this->billing->issueInvoiceForSubscription($sub, $request->user()));
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return ApiResponse::success(['invoice' => ['id' => $invoice->id, 'invoice_number' => $invoice->invoice_number, 'total' => $invoice->total, 'status' => $invoice->status]], status: 201);
    }

    public function recordManualPayment(Request $request, int $invoice): JsonResponse
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:120']]);
        $row = SaasInvoice::query()->withoutGlobalScope('company')->whereKey($invoice)->firstOrFail();
        try {
            $attempt = $this->withCompany($row->company_id, function () use ($row, $request, $data) {
                $attempt = $this->billing->recordManualPayment($row, $request->user(), $data['reference']);
                $sub = $this->subscription((int) $row->saas_subscription_id);
                if ($sub->status === SubscriptionStatus::PendingPayment) {
                    $this->lifecycle->activatePaid($sub, $request->user());
                }

                return $attempt;
            });
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return ApiResponse::success(['payment' => ['id' => $attempt->id, 'status' => $attempt->status, 'provider' => $attempt->provider]]);
    }

    public function extendTrial(Request $request, int $subscription): JsonResponse
    {
        $data = $request->validate(['extra_days' => ['required', 'integer', 'min:1', 'max:365']]);
        $sub = SaasSubscription::query()->withoutGlobalScope('company')->whereKey($subscription)->firstOrFail();
        try {
            $sub = $this->lifecycle->extendTrial($sub, (int) $data['extra_days'], $request->user());
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return ApiResponse::success(['subscription' => $sub]);
    }

    public function suspend(Request $request, int $subscription): JsonResponse
    {
        $sub = SaasSubscription::query()->withoutGlobalScope('company')->whereKey($subscription)->firstOrFail();
        try {
            $sub = $this->lifecycle->suspend($sub, $request->user());
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return ApiResponse::success(['subscription' => $sub]);
    }

    public function reactivate(Request $request, int $subscription): JsonResponse
    {
        $sub = SaasSubscription::query()->withoutGlobalScope('company')->whereKey($subscription)->firstOrFail();
        try {
            $sub = $this->lifecycle->reactivate($sub, $request->user());
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return ApiResponse::success(['subscription' => $sub]);
    }

    /**
     * Replaced by applyCompanyPlanChange (B1-S1). The global route took only a request ID, so an
     * operator could apply another company's request. It now changes nothing.
     */
    public function applyPlanChange(int $changeRequest): JsonResponse
    {
        return ApiResponse::error(
            'route_replaced',
            'Use POST /api/v1/platform/saas/companies/{company}/plan-change-requests/{changeRequest}/apply.',
            410,
        );
    }

    /** B1-S1: applies a plan-change request only when it belongs to the company in the path. */
    public function applyCompanyPlanChange(Request $request, int $company, int $changeRequest): JsonResponse
    {
        try {
            $sub = $this->lifecycle->applyPlanChangeForCompany($company, $changeRequest, $request->user());
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return ApiResponse::success(['subscription' => $sub]);
    }

    public function billingHistory(int $company): JsonResponse
    {
        return ApiResponse::success([
            'invoices' => SaasInvoice::query()->withoutGlobalScope('company')->where('company_id', $company)->with('lines')->orderByDesc('id')->limit(100)->get(),
            'payments' => SaasPaymentAttempt::query()->withoutGlobalScope('company')->where('company_id', $company)->orderByDesc('id')->limit(100)->get()->map(fn (SaasPaymentAttempt $payment): array => [
                'id' => $payment->id,
                // B1-S2: the stored invoice link, so a client can match a payment to its invoice.
                'saas_invoice_id' => $payment->saas_invoice_id === null ? null : (int) $payment->saas_invoice_id,
                'provider' => $payment->provider,
                'provider_reference' => $payment->provider_reference,
                'currency' => $payment->currency,
                'amount' => $payment->amount,
                'status' => $payment->status,
                'failure_code' => $payment->failure_code,
                'verified_at' => $payment->verified_at?->toIso8601String(),
            ])->all(),
        ]);
    }

    public function auditHistory(int $company): JsonResponse
    {
        $events = SaasSubscriptionEvent::query()
            ->withoutGlobalScope('company')
            ->where('company_id', $company)
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        return ApiResponse::success(['events' => $events]);
    }

    private function subscription(int $id): SaasSubscription
    {
        return SaasSubscription::query()->withoutGlobalScope('company')->whereKey($id)->firstOrFail();
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withCompany(int $companyId, callable $callback): mixed
    {
        $context = app(TenantContext::class);
        $context->set($companyId, null, 'owner');
        try {
            return $callback();
        } finally {
            $context->clear();
        }
    }
}
