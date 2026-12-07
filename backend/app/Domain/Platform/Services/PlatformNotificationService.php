<?php

namespace App\Domain\Platform\Services;

use App\Domain\Platform\Models\PlatformNotification;
use App\Domain\Platform\Models\PlatformNotificationRead;
use App\Domain\SaaS\Models\SaasInvoice;
use App\Domain\SaaS\Models\SaasSubscription;
use App\Domain\Tenancy\Models\Company;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

final class PlatformNotificationService
{
    public function record(string $type, string $title, string $body, ?int $companyId, ?string $dedupeKey = null): PlatformNotification
    {
        $attributes = ['type' => $type, 'title' => $title, 'body' => $body, 'company_id' => $companyId];
        if ($dedupeKey === null) {
            return PlatformNotification::query()->create($attributes);
        }

        return PlatformNotification::query()->firstOrCreate(['dedupe_key' => $dedupeKey], $attributes);
    }

    public function subscriptionChanged(SaasSubscription $subscription, string $event, ?string $status): void
    {
        $company = Company::query()->find($subscription->company_id);
        $name = $company->name ?? 'Company '.$subscription->company_id;
        $this->record(
            'subscription_lifecycle',
            'Subscription '.$status,
            $name.' · '.$event,
            $subscription->company_id,
            'lifecycle:'.$subscription->id.':'.$event.':'.($subscription->current_period_end->timestamp ?? $subscription->updated_at?->timestamp),
        );
    }

    public function paymentPending(SaasInvoice $invoice): void
    {
        $company = Company::query()->find($invoice->company_id);
        $name = $company->name ?? 'Company '.$invoice->company_id;
        $this->record(
            'payment_pending',
            'Payment pending',
            $name.' · invoice '.$invoice->invoice_number.' is unpaid.',
            $invoice->company_id,
            'invoice:'.$invoice->id.':pending',
        );
    }

    public function recordReminders(Carbon $now, bool $dryRun): int
    {
        $count = 0;
        foreach (config('saas.reminder_days_before_expiry', [7, 3, 1]) as $days) {
            $days = (int) $days;
            $target = $now->copy()->timezone(config('app.timezone'))->addDays($days)->toDateString();
            $start = Carbon::parse($target, (string) config('app.timezone'))->startOfDay()->utc();
            $end = Carbon::parse($target, (string) config('app.timezone'))->endOfDay()->utc();
            $rows = SaasSubscription::query()
                ->withoutGlobalScope('company')
                ->whereIn('status', ['trial_active', 'active'])
                ->where(function ($query) use ($start, $end): void {
                    $query->whereBetween('trial_ends_at', [$start, $end])
                        ->orWhereBetween('current_period_end', [$start, $end]);
                })
                ->get();
            foreach ($rows as $subscription) {
                $count++;
                if ($dryRun) {
                    continue;
                }
                $company = Company::query()->find($subscription->company_id);
                $name = $company->name ?? 'Company '.$subscription->company_id;
                $this->record(
                    'expiry_reminder',
                    ($subscription->is_complimentary ? 'Free access ends in ' : 'Renewal due in ').$days.' days',
                    $name.' · subscription '.$subscription->id,
                    $subscription->company_id,
                    'reminder:'.$subscription->id.':'.$days.':'.$target,
                );
            }
            if ($rows->isNotEmpty()) {
                Log::info('saas.subscription.renewal_reminder', [
                    'days_before' => $days,
                    'count' => $rows->count(),
                    'channel' => 'in_app',
                ]);
            }
        }

        return $count;
    }

    public function list(User $user, ?string $status, ?string $search, int $perPage): LengthAwarePaginator
    {
        $query = $this->forPlatform()->with('company')->latest('id');
        if ($status === 'unread') {
            $query->whereDoesntHave('reads', fn ($row) => $row->where('user_id', $user->id));
        } elseif ($status === 'read') {
            $query->whereHas('reads', fn ($row) => $row->where('user_id', $user->id));
        }
        if ($search !== null && $search !== '') {
            $query->where(function ($row) use ($search): void {
                $row->where('title', 'like', '%'.$search.'%')
                    ->orWhere('body', 'like', '%'.$search.'%')
                    ->orWhere('type', 'like', '%'.$search.'%');
            });
        }
        $page = $query->paginate($perPage);
        $readIds = PlatformNotificationRead::query()
            ->where('user_id', $user->id)
            ->whereIn('platform_notification_id', $page->getCollection()->pluck('id'))
            ->pluck('platform_notification_id');
        $page->getCollection()->transform(fn (PlatformNotification $row) => $this->payload($row, $readIds->contains($row->id)));

        return $page;
    }

    public function unreadCount(User $user): int
    {
        return $this->forPlatform()
            ->whereDoesntHave('reads', fn ($row) => $row->where('user_id', $user->id))
            ->count();
    }

    public function markRead(User $user, int $id): void
    {
        $notification = PlatformNotification::query()->findOrFail($id);
        PlatformNotificationRead::query()->firstOrCreate(
            ['platform_notification_id' => $notification->id, 'user_id' => $user->id],
            ['read_at' => now()],
        );
    }

    public function markAllRead(User $user): void
    {
        $ids = $this->forPlatform()
            ->whereDoesntHave('reads', fn ($row) => $row->where('user_id', $user->id))
            ->pluck('id');
        foreach ($ids as $id) {
            PlatformNotificationRead::query()->firstOrCreate(
                ['platform_notification_id' => $id, 'user_id' => $user->id],
                ['read_at' => now()],
            );
        }
    }

    /** @return Builder<PlatformNotification> */
    private function forPlatform(): Builder
    {
        return PlatformNotification::query()->where('type', '!=', 'support_reply');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(PlatformNotification $row, bool $read): array
    {
        return [
            'id' => $row->id,
            'type' => $row->type,
            'title' => $row->title,
            'body' => $row->body,
            'audience' => 'platform_admins',
            'company' => $row->company ? ['id' => $row->company->id, 'name' => $row->company->name] : null,
            'read' => $read,
            'created_at' => $row->created_at?->toISOString(),
        ];
    }
}
