<?php

namespace App\Domain\SaaS\Enums;

enum SubscriptionStatus: string
{
    case TrialActive = 'trial_active';
    case TrialExpired = 'trial_expired';
    case PendingPayment = 'pending_payment';
    case Active = 'active';
    case PastDue = 'past_due';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    case Suspended = 'suspended';

    /**
     * @return list<string>
     */
    public static function openStatuses(): array
    {
        return [
            self::TrialActive->value,
            self::PendingPayment->value,
            self::Active->value,
            self::PastDue->value,
            self::Suspended->value,
        ];
    }

    public function allowsOperationalAccess(): bool
    {
        // No invented grace period: past_due / expired / cancelled / suspended / trial_expired deny ops.
        return in_array($this, [self::TrialActive, self::Active], true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Expired, self::Cancelled, self::TrialExpired], true);
    }
}
