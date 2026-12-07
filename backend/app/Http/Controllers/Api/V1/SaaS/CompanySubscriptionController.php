<?php

namespace App\Http\Controllers\Api\V1\SaaS;

use App\Domain\SaaS\Enums\BillingInterval;
use App\Domain\SaaS\Enums\PlanStatus;
use App\Domain\SaaS\Enums\SubscriptionStatus;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\SaaS\Models\SaasInvoice;
use App\Domain\SaaS\Models\SaasPaymentAttempt;
use App\Domain\SaaS\Models\SaasPlan;
use App\Domain\SaaS\Models\SaasSubscription;
use App\Domain\SaaS\Services\BillingService;
use App\Domain\SaaS\Services\EntitlementService;
use App\Domain\SaaS\Services\SubscriptionLifecycleService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanySubscriptionController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly EntitlementService $entitlements,
        private readonly SubscriptionLifecycleService $lifecycle,
        private readonly BillingService $billing,
        private readonly OperationalAccess $access,
    ) {}

    public function plans(): JsonResponse
    {
        $plans = SaasPlan::query()
            ->where('status', PlanStatus::Active)
            ->with('currentVersion')
            ->orderBy('sort_order')
            ->get()
            ->map(fn (SaasPlan $p) => $this->serializePlan($p));

        return ApiResponse::success(['plans' => $plans]);
    }

    public function current(): JsonResponse
    {
        $companyId = (int) $this->tenant->companyId();
        $sub = SaasSubscription::query()
            ->where('company_id', $companyId)
            ->with(['plan', 'planVersion'])
            ->orderByDesc('id')
            ->first();

        return ApiResponse::success([
            'subscription' => $sub ? $this->serializeSubscription($sub) : null,
            'entitlements' => $this->entitlements->snapshot($companyId)->toArray(),
        ]);
    }

    public function entitlements(): JsonResponse
    {
        return ApiResponse::success([
            'entitlements' => $this->entitlements->snapshot((int) $this->tenant->companyId())->toArray(),
        ]);
    }

    public function usage(Request $request): JsonResponse
    {
        if (! $this->canReadBilling($request)) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $snap = $this->entitlements->snapshot((int) $this->tenant->companyId());

        return ApiResponse::success([
            'usage' => $snap->usage,
            'limits' => $snap->limits,
            'over_limit' => [
                'vehicles' => $this->isOver($snap->usage['vehicles'], $snap->limits['vehicles']),
                'drivers' => $this->isOver($snap->usage['drivers'], $snap->limits['drivers']),
                'users' => $this->isOver($snap->usage['users'], $snap->limits['users']),
                'storage_bytes' => $this->isOver($snap->usage['storage_bytes'], $snap->limits['storage_bytes']),
            ],
        ]);
    }

    public function startTrial(Request $request): JsonResponse
    {
        if (! $this->access->can($request->user(), 'subscription.manage')
            && ! $this->access->can($request->user(), 'company.settings.manage')) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }
        $data = $request->validate([
            'plan_id' => ['required', 'integer'],
        ]);

        // The trial length is the plan's. Only the platform may choose or extend it.
        try {
            $sub = $this->lifecycle->startTrial((int) $this->tenant->companyId(), (int) $data['plan_id'], $request->user(), $data);
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return ApiResponse::success(['subscription' => $this->serializeSubscription($sub)], status: 201);
    }

    public function requestPlanChange(Request $request): JsonResponse
    {
        if (! $this->access->can($request->user(), 'company.settings.manage')) {
            return ApiResponse::error('forbidden', 'Owner settings required.', 403);
        }
        $data = $request->validate([
            'plan_id' => ['required', 'integer'],
            'change_type' => ['nullable', 'string', 'in:upgrade,downgrade,interval_change'],
            'billing_interval' => ['nullable', 'string', 'in:monthly,yearly'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        try {
            $sub = $this->requireCurrentSubscription();
            $req = $this->lifecycle->requestPlanChange($sub, (int) $data['plan_id'], $request->user(), $data);
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return ApiResponse::success([
            'plan_change_request' => [
                'id' => $req->id,
                'uuid' => $req->uuid,
                'status' => $req->status,
                'change_type' => $req->change_type,
                'proration_blocked' => $req->proration_blocked,
            ],
        ], status: 201);
    }

    public function checkout(Request $request): JsonResponse
    {
        if (! $this->access->can($request->user(), 'company.settings.manage')) {
            return ApiResponse::error('forbidden', 'Owner settings required.', 403);
        }
        $data = $request->validate([
            'plan_id' => ['required', 'integer'],
            'billing_interval' => ['required', 'string', 'in:monthly,yearly'],
        ]);

        try {
            $sub = $this->lifecycle->beginCheckout(
                (int) $this->tenant->companyId(),
                (int) $data['plan_id'],
                BillingInterval::from($data['billing_interval']),
                $request->user(),
            );
            $invoice = $this->billing->issueInvoiceForSubscription($sub, $request->user());
            $prepared = $this->billing->prepareCheckoutPayment($sub, $invoice, $request->user());
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return ApiResponse::success([
            'subscription' => $this->serializeSubscription($sub),
            'invoice' => $this->serializeInvoice($invoice),
            'payment_attempt' => [
                'id' => $prepared['attempt']->id,
                'uuid' => $prepared['attempt']->uuid,
                'status' => $prepared['attempt']->status,
                'provider_reference' => $prepared['attempt']->provider_reference,
            ],
            'checkout' => $prepared['checkout'],
            'note' => 'Paid subscription activates only after verified provider event — never from client success alone.',
        ], status: 201);
    }

    public function paymentStatus(Request $request, string $uuid): JsonResponse
    {
        if (! $this->canReadBilling($request)) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $attempt = SaasPaymentAttempt::query()
            ->where('company_id', (int) $this->tenant->companyId())
            ->where('uuid', $uuid)
            ->firstOrFail();

        return ApiResponse::success([
            'payment_attempt' => [
                'uuid' => $attempt->uuid,
                'status' => $attempt->status,
                'amount' => (string) $attempt->amount,
                'currency' => $attempt->currency,
                'verified_at' => $attempt->verified_at?->toIso8601String(),
                'failure_code' => $attempt->failure_code,
            ],
        ]);
    }

    public function renew(Request $request): JsonResponse
    {
        if (! $this->access->can($request->user(), 'company.settings.manage')) {
            return ApiResponse::error('forbidden', 'Owner settings required.', 403);
        }
        try {
            $sub = $this->requireCurrentSubscription();
            // Renewal charges require verified payment when automatic renewal is disabled.
            if (! config('saas.automatic_renewal_charges_enabled')) {
                $invoice = $this->billing->issueInvoiceForSubscription($sub, $request->user());
                $prepared = $this->billing->prepareCheckoutPayment($sub, $invoice, $request->user());

                return ApiResponse::success([
                    'subscription' => $this->serializeSubscription($sub),
                    'invoice' => $this->serializeInvoice($invoice),
                    'payment_attempt' => [
                        'uuid' => $prepared['attempt']->uuid,
                        'status' => $prepared['attempt']->status,
                        'provider_reference' => $prepared['attempt']->provider_reference,
                    ],
                    'checkout' => $prepared['checkout'],
                    'note' => 'Automatic renewal charges disabled — complete verified payment to renew.',
                ]);
            }
            $sub = $this->lifecycle->renew($sub, $request->user());
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return ApiResponse::success(['subscription' => $this->serializeSubscription($sub)]);
    }

    public function invoices(Request $request): JsonResponse
    {
        if (! $this->canReadBilling($request)) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $rows = SaasInvoice::query()
            ->where('company_id', (int) $this->tenant->companyId())
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (SaasInvoice $i) => $this->serializeInvoice($i));

        return ApiResponse::success(['invoices' => $rows]);
    }

    private function canReadBilling(Request $request): bool
    {
        return $this->access->can($request->user(), 'subscription.read')
            || $this->access->can($request->user(), 'company.settings.manage');
    }

    private function requireCurrentSubscription(): SaasSubscription
    {
        $sub = SaasSubscription::query()
            ->where('company_id', (int) $this->tenant->companyId())
            ->whereIn('status', array_merge(SubscriptionStatus::openStatuses(), [
                SubscriptionStatus::TrialExpired->value,
                SubscriptionStatus::Expired->value,
            ]))
            ->orderByDesc('id')
            ->first();
        if ($sub === null) {
            throw new SaaSException('No subscription found.', 'subscription_missing', 404);
        }

        return $sub;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializePlan(SaasPlan $p): array
    {
        $v = $p->currentVersion;

        return [
            'id' => $p->id,
            'code' => $p->code,
            'name' => $p->name,
            'description' => $p->description,
            'status' => $p->status->value,
            'current_version' => $v ? [
                'id' => $v->id,
                'version_number' => $v->version_number,
                'currency' => $v->currency,
                'price_monthly' => $v->price_monthly !== null ? (string) $v->price_monthly : null,
                'price_yearly' => $v->price_yearly !== null ? (string) $v->price_yearly : null,
                'trial_enabled' => $v->trial_enabled,
                'trial_days' => $v->trial_days,
                'limits' => $v->limitsArray(),
                'feature_codes' => $v->feature_codes,
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeSubscription(SaasSubscription $s): array
    {
        return [
            'id' => $s->id,
            'uuid' => $s->uuid,
            'status' => $s->status->value,
            'access_type' => $s->accessType(),
            'is_complimentary' => $s->is_complimentary,
            'plan_id' => $s->saas_plan_id,
            'plan_name' => $s->plan?->name,
            'plan_version_id' => $s->saas_plan_version_id,
            'billing_interval' => $s->billing_interval?->value,
            'currency' => $s->currency,
            'price_snapshot' => $s->price_snapshot !== null ? (string) $s->price_snapshot : null,
            'trial_ends_at' => $s->trial_ends_at?->toIso8601String(),
            'current_period_end' => $s->current_period_end?->toIso8601String(),
            'entitlement_snapshot' => $s->entitlement_snapshot,
            'limits_snapshot' => $s->limits_snapshot,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeInvoice(SaasInvoice $i): array
    {
        return [
            'id' => $i->id,
            'uuid' => $i->uuid,
            'invoice_number' => $i->invoice_number,
            'currency' => $i->currency,
            'total' => (string) $i->total,
            'status' => $i->status,
            'issued_at' => $i->issued_at?->toIso8601String(),
            'paid_at' => $i->paid_at?->toIso8601String(),
        ];
    }

    private function isOver(int $usage, ?int $limit): bool
    {
        return $limit !== null && $usage > $limit;
    }
}
