<?php

namespace App\Console\Commands;

use App\Domain\Platform\Services\PlatformNotificationService;
use App\Domain\SaaS\Enums\SubscriptionStatus;
use App\Domain\SaaS\Models\SaasSubscription;
use App\Domain\SaaS\Services\SubscriptionLifecycleService;
use Illuminate\Console\Command;

/**
 * Idempotent scheduled processing for trial/subscription expiry detection.
 * Reminder rows are in-app platform notifications. Email, SMS, and push stay off.
 */
class ProcessSaasSubscriptionStatesCommand extends Command
{
    protected $signature = 'saas:process-subscription-states {--dry-run : Report only}';

    protected $description = 'Expire trials/subscriptions and emit configurable reminder events';

    public function handle(SubscriptionLifecycleService $lifecycle, PlatformNotificationService $notifications): int
    {
        $dry = (bool) $this->option('dry-run');
        $now = now();
        $expiredTrials = 0;
        $expiredSubs = 0;

        SaasSubscription::query()
            ->withoutGlobalScope('company')
            ->where('status', SubscriptionStatus::TrialActive)
            ->whereNotNull('trial_ends_at')
            ->where('trial_ends_at', '<=', $now)
            ->orderBy('id')
            ->chunkById(100, function ($rows) use ($lifecycle, $dry, &$expiredTrials): void {
                foreach ($rows as $sub) {
                    if ($dry) {
                        $this->line("Would expire trial #{$sub->id}");
                    } else {
                        $lifecycle->expireTrial($sub);
                    }
                    $expiredTrials++;
                }
            });

        SaasSubscription::query()
            ->withoutGlobalScope('company')
            ->where('status', SubscriptionStatus::Active)
            ->whereNotNull('current_period_end')
            ->where('current_period_end', '<=', $now)
            ->orderBy('id')
            ->chunkById(100, function ($rows) use ($lifecycle, $dry, &$expiredSubs): void {
                foreach ($rows as $sub) {
                    if ($dry) {
                        $this->line("Would expire subscription #{$sub->id}");
                    } else {
                        $lifecycle->expire($sub);
                    }
                    $expiredSubs++;
                }
            });

        $reminders = $notifications->recordReminders($now, $dry);

        $this->info("Trials expired: {$expiredTrials}; subscriptions expired: {$expiredSubs}; reminders: {$reminders}");

        return self::SUCCESS;
    }
}
