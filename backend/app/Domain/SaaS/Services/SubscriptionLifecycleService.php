<?php

namespace App\Domain\SaaS\Services;

use App\Domain\Platform\Services\PlatformNotificationService;
use App\Domain\SaaS\Enums\BillingInterval;
use App\Domain\SaaS\Enums\SubscriptionStatus;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\SaaS\Models\SaasPlanChangeRequest;
use App\Domain\SaaS\Models\SaasPlanVersion;
use App\Domain\SaaS\Models\SaasSubscription;
use App\Domain\SaaS\Models\SaasSubscriptionEvent;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SubscriptionLifecycleService
{
    public function __construct(
        private readonly PlanService $plans,
        private readonly AuditLogger $auditLogger,
        private readonly PlatformNotificationService $notifications,
    ) {}

    public function enableEnforcement(Company $company, User $actor): Company
    {
        $company->forceFill([
            'subscription_enforcement' => true,
            'subscription_onboarded_at' => $company->subscription_onboarded_at ?? now(),
        ])->save();
        $this->auditLogger->log('saas.company.enforcement_enabled', $actor, $company->id, $company);

        return $company->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function startTrial(int $companyId, int $planId, User $actor, array $data = []): SaasSubscription
    {
        return DB::transaction(function () use ($companyId, $planId, $actor, $data) {
            $company = Company::query()->whereKey($companyId)->lockForUpdate()->firstOrFail();
            $this->assertNoOpenSubscription($companyId);

            if (SaasSubscription::query()->where('company_id', $companyId)->where('trial_consumed', true)->exists()
                && ! config('saas.repeat_trial_allowed')) {
                throw new SaaSException(
                    'Trial already consumed. Repeat trials are blocked pending commercial policy.',
                    'subscription_trial_already_consumed',
                    422,
                    ['repeat_trial_allowed' => false],
                );
            }

            $version = $this->plans->requireActiveCurrentVersion($planId);
            if (! $version->trial_enabled) {
                throw new SaaSException('Selected plan version does not enable trials.', 'subscription_trial_disabled', 422);
            }
            $days = (int) ($data['trial_days'] ?? $version->trial_days ?? 0);
            if ($days < 1) {
                throw new SaaSException('Trial days must be configured on the plan version.', 'subscription_trial_days_required', 422);
            }

            $now = now();
            $sub = SaasSubscription::query()->create([
                'company_id' => $companyId,
                'saas_plan_id' => $version->saas_plan_id,
                'saas_plan_version_id' => $version->id,
                'status' => SubscriptionStatus::TrialActive,
                'currency' => $version->currency,
                'entitlement_snapshot' => $version->entitlement_snapshot,
                'limits_snapshot' => $version->limitsArray(),
                'trial_started_at' => $now,
                'trial_ends_at' => $now->copy()->addDays($days),
                'started_at' => $now,
                'trial_consumed' => true,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $company->forceFill([
                'subscription_enforcement' => true,
                'subscription_onboarded_at' => $company->subscription_onboarded_at ?? $now,
            ])->save();

            $this->recordEvent($sub, 'trial.activated', null, SubscriptionStatus::TrialActive->value, $actor);
            $this->auditLogger->log('saas.subscription.trial_activated', $actor, $companyId, $sub);

            return $sub->fresh(['plan', 'planVersion']);
        });
    }

    public function expireTrial(SaasSubscription $subscription, ?User $actor = null): SaasSubscription
    {
        return $this->transition(
            $subscription,
            SubscriptionStatus::TrialExpired,
            'trial.expired',
            $actor,
            ['expired_at' => now()],
        );
    }

    public function extendTrial(SaasSubscription $subscription, int $extraDays, User $actor): SaasSubscription
    {
        if ($subscription->status !== SubscriptionStatus::TrialActive
            && $subscription->status !== SubscriptionStatus::TrialExpired) {
            throw new SaaSException('Trial extension only allowed for trial states.', 'subscription_trial_extend_invalid', 422);
        }

        return DB::transaction(function () use ($subscription, $extraDays, $actor) {
            $locked = SaasSubscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            $base = $locked->trial_ends_at && $locked->trial_ends_at->isFuture()
                ? $locked->trial_ends_at
                : now();
            $locked->forceFill([
                'status' => SubscriptionStatus::TrialActive,
                'trial_ends_at' => $base->copy()->addDays($extraDays),
                'expired_at' => null,
                'updated_by' => $actor->id,
            ])->save();
            $this->recordEvent($locked, 'trial.extended', $subscription->status->value, SubscriptionStatus::TrialActive->value, $actor, [
                'extra_days' => $extraDays,
            ]);
            $this->auditLogger->log('saas.subscription.trial_extended', $actor, $locked->company_id, $locked);

            return $locked->fresh();
        });
    }

    /**
     * Prepare paid subscription awaiting verified payment.
     */
    public function beginCheckout(int $companyId, int $planId, BillingInterval $interval, User $actor): SaasSubscription
    {
        return DB::transaction(function () use ($companyId, $planId, $interval, $actor) {
            $this->assertNoOpenSubscription($companyId, allowStatuses: [
                SubscriptionStatus::TrialActive->value,
                SubscriptionStatus::TrialExpired->value,
                SubscriptionStatus::PendingPayment->value,
                SubscriptionStatus::Expired->value,
                SubscriptionStatus::Cancelled->value,
            ]);

            $version = $this->plans->requireActiveCurrentVersion($planId);
            $price = $interval === BillingInterval::Yearly
                ? $version->price_yearly
                : $version->price_monthly;
            if ($price === null) {
                throw new SaaSException('Price not configured for billing interval.', 'subscription_price_missing', 422);
            }

            // Close existing trial/pending without deleting history.
            $toSupersede = SaasSubscription::query()
                ->where('company_id', $companyId)
                ->whereIn('status', [
                    SubscriptionStatus::TrialActive->value,
                    SubscriptionStatus::PendingPayment->value,
                ])
                ->get();
            foreach ($toSupersede as $existing) {
                $from = $existing->status->value;
                $existing->forceFill([
                    'status' => SubscriptionStatus::Cancelled,
                    'cancelled_at' => now(),
                    'cancel_reason' => 'superseded_by_checkout',
                    'updated_by' => $actor->id,
                ])->save();
                $this->recordEvent($existing, 'subscription.superseded', $from, SubscriptionStatus::Cancelled->value, $actor);
            }

            $sub = SaasSubscription::query()->create([
                'company_id' => $companyId,
                'saas_plan_id' => $version->saas_plan_id,
                'saas_plan_version_id' => $version->id,
                'status' => SubscriptionStatus::PendingPayment,
                'billing_interval' => $interval,
                'currency' => $version->currency,
                'price_snapshot' => Money::normalize((string) $price),
                'entitlement_snapshot' => $version->entitlement_snapshot,
                'limits_snapshot' => $version->limitsArray(),
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            Company::query()->whereKey($companyId)->update([
                'subscription_enforcement' => true,
                'subscription_onboarded_at' => now(),
            ]);

            $this->recordEvent($sub, 'checkout.started', null, SubscriptionStatus::PendingPayment->value, $actor);
            $this->auditLogger->log('saas.subscription.checkout_started', $actor, $companyId, $sub);

            return $sub->fresh(['plan', 'planVersion']);
        });
    }

    public function activatePaid(SaasSubscription $subscription, ?User $actor = null): SaasSubscription
    {
        $interval = $subscription->billing_interval ?? BillingInterval::Monthly;
        $start = now();
        $end = $interval === BillingInterval::Yearly
            ? $start->copy()->addYear()
            : $start->copy()->addMonth();

        return $this->transition($subscription, SubscriptionStatus::Active, 'subscription.activated', $actor, [
            'started_at' => $start,
            'current_period_start' => $start,
            'current_period_end' => $end,
            'expired_at' => null,
            'cancelled_at' => null,
            'suspended_at' => null,
        ]);
    }

    public function markPastDue(SaasSubscription $subscription, ?User $actor = null): SaasSubscription
    {
        return $this->transition($subscription, SubscriptionStatus::PastDue, 'payment.failed', $actor);
    }

    public function expire(SaasSubscription $subscription, ?User $actor = null): SaasSubscription
    {
        return $this->transition($subscription, SubscriptionStatus::Expired, 'subscription.expired', $actor, [
            'expired_at' => now(),
        ]);
    }

    public function cancel(SaasSubscription $subscription, User $actor, ?string $reason = null): SaasSubscription
    {
        return $this->transition($subscription, SubscriptionStatus::Cancelled, 'subscription.cancelled', $actor, [
            'cancelled_at' => now(),
            'cancel_reason' => $reason,
        ]);
    }

    public function suspend(SaasSubscription $subscription, User $actor): SaasSubscription
    {
        return $this->transition($subscription, SubscriptionStatus::Suspended, 'subscription.suspended', $actor, [
            'suspended_at' => now(),
        ]);
    }

    public function reactivate(SaasSubscription $subscription, User $actor): SaasSubscription
    {
        if ($subscription->status !== SubscriptionStatus::Suspended) {
            throw new SaaSException('Only suspended subscriptions can be reactivated.', 'subscription_reactivate_invalid', 422);
        }

        return $this->transition($subscription, SubscriptionStatus::Active, 'subscription.reactivated', $actor, [
            'suspended_at' => null,
        ]);
    }

    public function renew(SaasSubscription $subscription, ?User $actor = null): SaasSubscription
    {
        if ($subscription->status !== SubscriptionStatus::Active && $subscription->status !== SubscriptionStatus::PastDue) {
            throw new SaaSException('Subscription not renewable in current status.', 'subscription_renew_invalid', 422);
        }
        $this->assertBillable($subscription);
        $interval = $subscription->billing_interval ?? BillingInterval::Monthly;
        $start = $subscription->current_period_end && $subscription->current_period_end->isFuture()
            ? $subscription->current_period_end->copy()
            : now();
        $end = $interval === BillingInterval::Yearly ? $start->copy()->addYear() : $start->copy()->addMonth();

        return $this->transition($subscription, SubscriptionStatus::Active, 'subscription.renewed', $actor, [
            'current_period_start' => $start,
            'current_period_end' => $end,
            'expired_at' => null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function requestPlanChange(SaasSubscription $subscription, int $toPlanId, User $actor, array $data = []): SaasPlanChangeRequest
    {
        $this->assertBillable($subscription);
        $toVersion = $this->plans->requireActiveCurrentVersion($toPlanId);
        $changeType = $this->priceChangeDirection($subscription, $toVersion);
        $requested = (string) ($data['change_type'] ?? $changeType);
        if ($requested !== $changeType) {
            throw new SaaSException(
                'The price for this billing cycle is a '.$changeType.'.',
                'plan_change_direction_mismatch',
                422,
            );
        }

        $req = SaasPlanChangeRequest::query()->create([
            'company_id' => $subscription->company_id,
            'saas_subscription_id' => $subscription->id,
            'from_plan_version_id' => $subscription->saas_plan_version_id,
            'to_plan_version_id' => $toVersion->id,
            'change_type' => $changeType,
            'status' => 'pending',
            'billing_interval' => $data['billing_interval'] ?? $subscription->billing_interval?->value,
            'notes' => [
                'message' => $data['notes'] ?? null,
                'proration_policy' => 'blocked_pending_commercial_decision',
            ],
            'proration_blocked' => ! config('saas.proration_enabled'),
            'requested_by' => $actor->id,
        ]);

        $this->auditLogger->log('saas.plan_change.requested', $actor, $subscription->company_id, $req);

        return $req;
    }

    /**
     * Upgrade or downgrade is the target price versus the stored price for the subscription's own cycle and currency.
     */
    private function priceChangeDirection(SaasSubscription $subscription, SaasPlanVersion $toVersion): string
    {
        $interval = $subscription->billing_interval;
        if ($interval === null) {
            throw new SaaSException('This subscription has no billing cycle to compare.', 'plan_change_interval_missing', 422);
        }
        if (strtoupper((string) $toVersion->currency) !== strtoupper((string) $subscription->currency)) {
            throw new SaaSException('The plan currency does not match this subscription.', 'plan_change_currency_mismatch', 422);
        }
        $target = $interval === BillingInterval::Yearly ? $toVersion->price_yearly : $toVersion->price_monthly;
        if ($target === null || $subscription->price_snapshot === null) {
            throw new SaaSException('A price is required for this billing cycle.', 'plan_change_price_missing', 422);
        }
        $compared = Money::compare(Money::normalize((string) $target), Money::normalize((string) $subscription->price_snapshot));
        if ($compared === 0) {
            throw new SaaSException('The price is unchanged for this billing cycle.', 'plan_change_same_price', 422);
        }

        return $compared > 0 ? 'upgrade' : 'downgrade';
    }

    /**
     * Apply approved plan change without inventing proration — keeps new version snapshot only.
     * Delegates to the company-bound path so the request's own company is always enforced.
     */
    public function applyPlanChange(SaasPlanChangeRequest $request, User $actor): SaasSubscription
    {
        return $this->applyPlanChangeForCompany((int) $request->company_id, (int) $request->id, $actor);
    }

    /**
     * B1-S1: apply a plan-change request only for the company the operator is acting on.
     *
     * Works without tenant context (a clean platform session): every lookup removes the tenant
     * scope and filters by the expected company explicitly. The request and its subscription are
     * locked in one transaction, and the request's status is checked under the lock, so a
     * concurrent second apply sees `applied` and changes nothing. A request belonging to another
     * company is reported as not found, without revealing that the ID exists.
     */
    public function applyPlanChangeForCompany(int $companyId, int $requestId, User $actor): SaasSubscription
    {
        return DB::transaction(function () use ($companyId, $requestId, $actor) {
            $request = SaasPlanChangeRequest::query()
                ->withoutGlobalScope('company')
                ->where('company_id', $companyId)
                ->whereKey($requestId)
                ->lockForUpdate()
                ->first();
            if ($request === null) {
                throw new SaaSException('Plan change request not found for this company.', 'plan_change_not_found', 404);
            }
            if ($request->status !== 'pending' && $request->status !== 'approved') {
                throw new SaaSException('Plan change not applyable.', 'subscription_plan_change_invalid', 422);
            }

            $sub = SaasSubscription::query()
                ->withoutGlobalScope('company')
                ->where('company_id', $companyId)
                ->whereKey($request->saas_subscription_id)
                ->lockForUpdate()
                ->first();
            $currentId = SaasSubscription::query()
                ->withoutGlobalScope('company')
                ->where('company_id', $companyId)
                ->max('id');
            if ($sub === null || (int) $currentId !== (int) $sub->id) {
                throw new SaaSException(
                    'The plan change request is for a subscription that is no longer the company\'s current one.',
                    'subscription_changed',
                    409,
                );
            }

            $version = SaasPlanVersion::query()->whereKey($request->to_plan_version_id)->firstOrFail();
            $interval = $request->billing_interval
                ? BillingInterval::from($request->billing_interval)
                : ($sub->billing_interval ?? BillingInterval::Monthly);
            $price = $interval === BillingInterval::Yearly ? $version->price_yearly : $version->price_monthly;

            $from = $sub->status->value;
            $sub->forceFill([
                'saas_plan_id' => $version->saas_plan_id,
                'saas_plan_version_id' => $version->id,
                'billing_interval' => $interval,
                'currency' => $version->currency,
                'price_snapshot' => $price !== null ? Money::normalize((string) $price) : $sub->price_snapshot,
                'entitlement_snapshot' => $version->entitlement_snapshot,
                'limits_snapshot' => $version->limitsArray(),
                'updated_by' => $actor->id,
            ])->save();

            $request->forceFill([
                'status' => 'applied',
                'resolved_by' => $actor->id,
                'resolved_at' => now(),
            ])->save();

            $this->recordEvent($sub, 'plan_change.applied', $from, $sub->status->value, $actor, [
                'change_request_id' => $request->id,
                'proration_blocked' => $request->proration_blocked,
            ]);

            return $sub->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function transition(
        SaasSubscription $subscription,
        SubscriptionStatus $to,
        string $event,
        ?User $actor,
        array $attributes = [],
    ): SaasSubscription {
        return DB::transaction(function () use ($subscription, $to, $event, $actor, $attributes) {
            // The scheduled expiry run has no tenant context; the caller already holds the row, and
            // the company stays pinned to it.
            $locked = SaasSubscription::query()->withoutGlobalScope('company')
                ->where('company_id', $subscription->company_id)
                ->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status->value;
            $locked->forceFill(array_merge($attributes, [
                'status' => $to,
                'updated_by' => $actor?->id,
            ]))->save();
            $this->recordEvent($locked, $event, $from, $to->value, $actor);
            if ($actor !== null) {
                $this->auditLogger->log('saas.subscription.'.$event, $actor, $locked->company_id, $locked);
            }

            return $locked->fresh(['plan', 'planVersion']);
        });
    }

    /** Complimentary access is never renewed, invoiced or re-priced. */
    public function assertBillable(SaasSubscription $subscription): void
    {
        if ($subscription->is_complimentary) {
            throw new SaaSException(
                'This is complimentary access. Convert it to a paid plan before billing it.',
                'subscription_complimentary',
                422,
            );
        }
    }

    /**
     * @param  list<string>|null  $allowStatuses  if set, existing open statuses outside this list still block
     */
    private function assertNoOpenSubscription(int $companyId, ?array $allowStatuses = null): void
    {
        $query = SaasSubscription::query()
            ->where('company_id', $companyId)
            ->whereIn('status', SubscriptionStatus::openStatuses());
        if ($allowStatuses !== null) {
            $query->whereNotIn('status', $allowStatuses);
        }
        if ($query->exists()) {
            throw new SaaSException(
                'An open subscription already exists for this company.',
                'subscription_concurrent_open',
                409,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function recordEvent(
        SaasSubscription $sub,
        string $type,
        ?string $from,
        ?string $to,
        ?User $actor,
        array $payload = [],
    ): void {
        SaasSubscriptionEvent::query()->create([
            'company_id' => $sub->company_id,
            'saas_subscription_id' => $sub->id,
            'event_type' => $type,
            'from_status' => $from,
            'to_status' => $to,
            'payload' => $payload,
            'actor_user_id' => $actor?->id,
            'occurred_at' => now(),
        ]);
        $this->notifications->subscriptionChanged($sub, $type, $to);
    }
}
