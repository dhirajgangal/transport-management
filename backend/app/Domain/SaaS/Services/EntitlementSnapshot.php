<?php

namespace App\Domain\SaaS\Services;

use App\Domain\SaaS\Enums\SubscriptionStatus;
use App\Domain\SaaS\Models\SaasSubscription;

/**
 * Server-authoritative entitlement evaluation result.
 */
final class EntitlementSnapshot
{
    /**
     * @param  list<string>  $featureCodes
     * @param  array{vehicles: int|null, drivers: int|null, users: int|null, storage_bytes: int|null}  $limits
     * @param  array{vehicles: int, drivers: int, users: int, storage_bytes: int}  $usage
     * @param  array<string, mixed>  $policies
     */
    public function __construct(
        public readonly string $mode,
        public readonly bool $allowsOperationalAccess,
        public readonly ?SubscriptionStatus $status,
        public readonly ?int $subscriptionId,
        public readonly ?int $planVersionId,
        public readonly array $featureCodes,
        public readonly array $limits,
        public readonly array $usage,
        public readonly array $policies,
        public readonly ?string $denyCode = null,
        public readonly ?string $denyMessage = null,
        public readonly ?string $expiresAt = null,
    ) {}

    public function hasFeature(string $code): bool
    {
        if ($this->mode === 'compatibility_open') {
            return true;
        }

        return in_array($code, $this->featureCodes, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'mode' => $this->mode,
            'allows_operational_access' => $this->allowsOperationalAccess,
            'status' => $this->status?->value,
            'subscription_id' => $this->subscriptionId,
            'plan_version_id' => $this->planVersionId,
            'feature_codes' => $this->featureCodes,
            'limits' => $this->limits,
            'usage' => $this->usage,
            'expires_at' => $this->expiresAt,
            'deny_code' => $this->denyCode,
            'deny_message' => $this->denyMessage,
            'policies' => $this->policies,
            'entitlements_server_authoritative' => true,
            'billing_implemented' => (bool) config('saas.billing_implemented'),
            'live_gateway_enabled' => (bool) config('saas.live_gateway_enabled'),
            'pending_ops_preserved_on_entitlement_change' => true,
        ];
    }

    public static function fromSubscription(SaasSubscription $sub, array $usage): self
    {
        $features = is_array($sub->entitlement_snapshot['feature_codes'] ?? null)
            ? $sub->entitlement_snapshot['feature_codes']
            : [];
        $limits = is_array($sub->limits_snapshot)
            ? [
                'vehicles' => $sub->limits_snapshot['vehicles'] ?? null,
                'drivers' => $sub->limits_snapshot['drivers'] ?? null,
                'users' => $sub->limits_snapshot['users'] ?? null,
                'storage_bytes' => $sub->limits_snapshot['storage_bytes'] ?? null,
            ]
            : ['vehicles' => null, 'drivers' => null, 'users' => null, 'storage_bytes' => null];

        // The end date applies at once, not only when the scheduled command next runs.
        $status = match (true) {
            $sub->status === SubscriptionStatus::TrialActive && $sub->trial_ends_at?->isPast() === true => SubscriptionStatus::TrialExpired,
            $sub->status === SubscriptionStatus::Active && $sub->current_period_end?->isPast() === true => SubscriptionStatus::Expired,
            default => $sub->status,
        };
        $allows = $status->allowsOperationalAccess();
        $denyCode = null;
        $denyMessage = null;
        if (! $allows) {
            $denyCode = match ($status) {
                SubscriptionStatus::TrialExpired => 'subscription_trial_expired',
                SubscriptionStatus::Expired => 'subscription_expired',
                SubscriptionStatus::Cancelled => 'subscription_cancelled',
                SubscriptionStatus::Suspended => 'subscription_suspended',
                SubscriptionStatus::PastDue => 'subscription_past_due',
                SubscriptionStatus::PendingPayment => 'subscription_pending_payment',
                default => 'subscription_inactive',
            };
            $denyMessage = 'Subscription does not allow operational access.';
        }

        $expires = $status === SubscriptionStatus::TrialActive
            ? $sub->trial_ends_at?->toIso8601String()
            : $sub->current_period_end?->toIso8601String();

        return new self(
            mode: 'enforced',
            allowsOperationalAccess: $allows,
            status: $status,
            subscriptionId: $sub->id,
            planVersionId: $sub->saas_plan_version_id,
            featureCodes: $features,
            limits: $limits,
            usage: $usage,
            policies: [
                'grace_period_enabled' => (bool) config('saas.grace_period_enabled'),
                'proration_enabled' => (bool) config('saas.proration_enabled'),
                'repeat_trial_allowed' => (bool) config('saas.repeat_trial_allowed'),
            ],
            denyCode: $denyCode,
            denyMessage: $denyMessage,
            expiresAt: $expires,
        );
    }
}
