<?php

namespace App\Domain\SaaS\Support;

use App\Domain\SaaS\Enums\SubscriptionStatus;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * How a company currently gets access, as one value for badges and filters.
 * The row rule is SaasSubscription::accessType(); filter() is the same rule in SQL.
 */
final class SubscriptionAccessType
{
    public const PAID = 'paid';

    public const TRIAL = 'trial';

    public const COMPLIMENTARY = 'complimentary';

    public const LIFETIME = 'lifetime';

    public const EXPIRED = 'expired';

    public const SUSPENDED = 'suspended';

    public const NONE = 'none';

    /** `complimentary` includes lifetime; `lifetime` is only access without an end date. */
    public const FILTERS = [self::PAID, self::TRIAL, self::COMPLIMENTARY, self::LIFETIME, self::EXPIRED, self::SUSPENDED];

    /**
     * Narrows a query already joined to each company's current `saas_subscriptions` row.
     */
    public static function filter(Builder $query, string $type): void
    {
        $status = 'saas_subscriptions.status';
        $free = 'saas_subscriptions.is_complimentary';
        $end = 'saas_subscriptions.current_period_end';
        $trialEnd = 'saas_subscriptions.trial_ends_at';
        $now = now();
        $running = function ($inner) use ($end, $now): void {
            $inner->whereNull($end)->orWhere($end, '>', $now);
        };

        match ($type) {
            self::PAID => $query->where($status, SubscriptionStatus::Active->value)->where($free, false)->where($running),
            self::COMPLIMENTARY => $query->where($status, SubscriptionStatus::Active->value)->where($free, true)->where($running),
            self::LIFETIME => $query->where($status, SubscriptionStatus::Active->value)->where($free, true)->whereNull($end),
            self::TRIAL => $query->where($status, SubscriptionStatus::TrialActive->value)
                ->where(fn ($inner) => $inner->whereNull($trialEnd)->orWhere($trialEnd, '>', $now)),
            self::EXPIRED => $query->where(function ($inner) use ($status, $end, $trialEnd, $now): void {
                $inner->whereIn($status, [SubscriptionStatus::Expired->value, SubscriptionStatus::TrialExpired->value])
                    ->orWhere(fn ($row) => $row->where($status, SubscriptionStatus::Active->value)->where($end, '<=', $now))
                    ->orWhere(fn ($row) => $row->where($status, SubscriptionStatus::TrialActive->value)->where($trialEnd, '<=', $now));
            }),
            self::SUSPENDED => $query->where($status, SubscriptionStatus::Suspended->value),
            default => null,
        };
    }
}
