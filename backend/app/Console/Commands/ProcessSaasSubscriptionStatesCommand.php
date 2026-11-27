<?php

namespace App\Console\Commands;

use App\Domain\SaaS\Enums\SubscriptionStatus;
use App\Domain\SaaS\Models\SaasSubscription;
use App\Domain\SaaS\Services\SubscriptionLifecycleService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Idempotent scheduled processing for trial/subscription expiry detection.
 * Reminder events are logged only in tests/dev — no external notifications.
 */
class ProcessSaasSubscriptionStatesCommand extends Command
{
    protected $signature = 'saas:process-subscription-states {--dry-run : Report only}';

    protected $description = 'Expire trials/subscriptions and emit configurable reminder events';

    public function handle(SubscriptionLifecycleService $lifecycle): int
    {
        $dry = (bool) $this->option('dry-run');
        $now = now();
        $expiredTrials = 0;
        $expiredSubs = 0;
        $reminders = 0;

        SaasSubscription::query()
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

        $reminderDays = config('saas.reminder_days_before_expiry', [7, 3, 1]);
        foreach ($reminderDays as $days) {
            $target = $now->copy()->addDays((int) $days)->toDateString();
            $count = SaasSubscription::query()
                ->whereIn('status', [SubscriptionStatus::TrialActive->value, SubscriptionStatus::Active->value])
                ->where(function ($q) use ($target): void {
                    $q->whereDate('trial_ends_at', $target)
                        ->orWhereDate('current_period_end', $target);
                })
                ->count();
            $reminders += $count;
            if ($count > 0) {
                Log::info('saas.subscription.renewal_reminder', [
                    'days_before' => (int) $days,
                    'count' => $count,
                    'channel' => 'log_only',
                ]);
            }
        }

        $this->info("Trials expired: {$expiredTrials}; subscriptions expired: {$expiredSubs}; reminders: {$reminders}");

        return self::SUCCESS;
    }
}
