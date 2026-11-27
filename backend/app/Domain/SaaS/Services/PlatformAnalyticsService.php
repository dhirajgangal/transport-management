<?php

namespace App\Domain\SaaS\Services;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\SaaS\Enums\BillingInterval;
use App\Domain\SaaS\Enums\SubscriptionStatus;
use App\Domain\SaaS\Models\SaasInvoice;
use App\Domain\SaaS\Models\SaasPaymentAttempt;
use App\Domain\SaaS\Models\SaasSubscription;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanyMembership;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Platform read models. Current subscription means the newest row per company.
 * Contracted MRR uses that row's price snapshot, not the current catalog price.
 */
final class PlatformAnalyticsService
{
    /**
     * @return array<string, mixed>
     */
    public function dashboard(Carbon $from, Carbon $to): array
    {
        $companyCounts = $this->companyStatusCounts();
        $companyCounts['new_in_period'] = Company::query()
            ->whereBetween('created_at', [$from, $to])
            ->count();

        $lifecycle = $this->lifecycleCounts();
        $growth = $this->growth($from, $to);

        return [
            'period' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'timezone' => 'Asia/Kolkata',
            ],
            'companies' => $companyCounts,
            'subscriptions' => $lifecycle,
            'upcoming_period_expirations' => $this->upcomingExpirations(),
            'automatic_renewals' => [
                'available' => false,
                'reason' => 'automatic_renewal_charges_enabled is false',
            ],
            'growth' => $growth,
            'revenue' => $this->revenue(),
            'runtime' => [
                'live_gateway_enabled' => (bool) config('saas.live_gateway_enabled'),
                'automatic_renewal_charges_enabled' => (bool) config('saas.automatic_renewal_charges_enabled'),
                'test_provider' => (string) config('saas.test_provider.name'),
            ],
        ];
    }

    /**
     * @return array<string, int>
     */
    public function companyStatusCounts(): array
    {
        $counts = array_fill_keys(CompanyStatus::values(), 0);
        $rows = Company::query()->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->get();
        foreach ($rows as $row) {
            $attributes = $row->getAttributes();
            $status = (string) ($attributes['status'] ?? '');
            $counts[$status] = (int) ($attributes['aggregate'] ?? 0);
        }
        $counts['total'] = array_sum(array_intersect_key($counts, array_flip(CompanyStatus::values())));

        return $counts;
    }

    /**
     * @param  list<int>  $companyIds
     * @return list<array<string, mixed>>
     */
    public function companySummaries(array $companyIds): array
    {
        $ids = array_values(array_unique(array_filter($companyIds, fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $members = CompanyMembership::query()
            ->whereIn('company_id', $ids)
            ->where('status', MembershipStatus::Active)
            ->selectRaw('company_id, COUNT(*) as aggregate')
            ->groupBy('company_id')
            ->pluck('aggregate', 'company_id');
        $vehicles = Vehicle::query()
            ->withoutGlobalScope('company')
            ->whereIn('company_id', $ids)
            ->selectRaw('company_id, COUNT(*) as aggregate')
            ->groupBy('company_id')
            ->pluck('aggregate', 'company_id');
        $subscriptions = $this->currentSubscriptions()
            ->with('plan:id,name,code')
            ->whereIn('saas_subscriptions.company_id', $ids)
            ->get()
            ->keyBy('company_id');

        $rows = [];
        foreach ($ids as $id) {
            $subscription = $subscriptions->get($id);
            $rows[] = [
                'company_id' => $id,
                'member_count' => (int) ($members[$id] ?? 0),
                'vehicle_count' => (int) ($vehicles[$id] ?? 0),
                'subscription_status' => $subscription?->status?->value,
                'plan_name' => $subscription?->plan?->name,
                'plan_version_id' => $subscription?->saas_plan_version_id,
                'period_end' => $subscription?->current_period_end?->toIso8601String(),
                'trial_ends_at' => $subscription?->trial_ends_at?->toIso8601String(),
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, int>
     */
    public function planSubscriberCounts(): array
    {
        return $this->currentSubscriptions()
            ->selectRaw('saas_plan_id, COUNT(*) as aggregate')
            ->groupBy('saas_plan_id')
            ->pluck('aggregate', 'saas_plan_id')
            ->map(fn ($count): int => (int) $count)
            ->all();
    }

    /**
     * @return array{rows: list<array<string, mixed>>, counts: array<string, int|string>, total: int}
     */
    public function subscriptionDirectory(int $page, int $perPage, ?string $search, ?string $status): array
    {
        $query = Company::query()->orderByDesc('companies.id');
        if ($search !== null && $search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($inner) use ($like): void {
                $inner->where('companies.name', 'like', $like)->orWhere('companies.code', 'like', $like);
            });
        }

        $latest = $this->latestSubscriptionIdQuery();
        $query->leftJoinSub($latest, 'current_subscription', 'current_subscription.company_id', '=', 'companies.id')
            ->leftJoin('saas_subscriptions', 'saas_subscriptions.id', '=', 'current_subscription.id')
            ->leftJoin('saas_plans', 'saas_plans.id', '=', 'saas_subscriptions.saas_plan_id')
            ->leftJoin('saas_plan_versions', 'saas_plan_versions.id', '=', 'saas_subscriptions.saas_plan_version_id');

        if ($status === 'none') {
            $query->whereNull('saas_subscriptions.id');
        } elseif ($status !== null && $status !== '' && $status !== 'all') {
            $query->where('saas_subscriptions.status', $status);
        }

        $total = (clone $query)->count('companies.id');
        $rows = $query
            ->forPage($page, $perPage)
            ->get([
                'companies.id as company_id',
                'companies.name as company_name',
                'companies.code as company_code',
                'companies.status as company_status',
                'saas_subscriptions.id as subscription_id',
                'saas_subscriptions.status as subscription_status',
                'saas_subscriptions.billing_interval',
                'saas_subscriptions.currency',
                'saas_subscriptions.price_snapshot',
                'saas_subscriptions.trial_ends_at',
                'saas_subscriptions.current_period_end',
                'saas_plans.name as plan_name',
                'saas_plans.code as plan_code',
                'saas_plan_versions.version_number as plan_version',
            ]);

        return [
            'rows' => $rows->map(function (Company $row): array {
                $attributes = $row->getAttributes();
                $price = $attributes['price_snapshot'] ?? null;

                return [
                    'company_id' => (int) ($attributes['company_id'] ?? 0),
                    'company_name' => $attributes['company_name'] ?? null,
                    'company_code' => $attributes['company_code'] ?? null,
                    'company_status' => (string) ($attributes['company_status'] ?? ''),
                    'subscription_id' => isset($attributes['subscription_id']) ? (int) $attributes['subscription_id'] : null,
                    'subscription_status' => $attributes['subscription_status'] ?? null,
                    'plan_name' => $attributes['plan_name'] ?? null,
                    'plan_code' => $attributes['plan_code'] ?? null,
                    'plan_version' => isset($attributes['plan_version']) ? (int) $attributes['plan_version'] : null,
                    'billing_interval' => $attributes['billing_interval'] ?? null,
                    'currency' => $attributes['currency'] ?? null,
                    'price_snapshot' => $price === null ? null : Money::toApiString((string) $price),
                    'trial_ends_at' => empty($attributes['trial_ends_at']) ? null : Carbon::parse((string) $attributes['trial_ends_at'])->toIso8601String(),
                    'current_period_end' => empty($attributes['current_period_end']) ? null : Carbon::parse((string) $attributes['current_period_end'])->toIso8601String(),
                    'renewal_available' => false,
                ];
            })->all(),
            'counts' => $this->lifecycleCounts(),
            'total' => $total,
        ];
    }

    /**
     * @return Builder<SaasSubscription>
     */
    private function currentSubscriptions(): Builder
    {
        $latest = $this->latestSubscriptionIdQuery();

        return SaasSubscription::query()
            ->withoutGlobalScope('company')
            ->joinSub($latest, 'latest_subscription', 'latest_subscription.id', '=', 'saas_subscriptions.id');
    }

    private function latestSubscriptionIdQuery(): \Illuminate\Database\Query\Builder
    {
        return DB::table('saas_subscriptions')
            ->selectRaw('company_id, MAX(id) as id')
            ->groupBy('company_id');
    }

    /**
     * @return array<string, int|string>
     */
    private function lifecycleCounts(): array
    {
        $counts = [
            'entity' => 'current_subscription',
            'active' => 0,
            'trial' => 0,
            'expired' => 0,
            'suspended' => 0,
            'past_due' => 0,
            'pending_payment' => 0,
            'cancelled' => 0,
            'none' => 0,
        ];
        $rows = $this->currentSubscriptions()
            ->selectRaw('saas_subscriptions.status, COUNT(*) as aggregate')
            ->groupBy('saas_subscriptions.status')
            ->get();
        foreach ($rows as $row) {
            $attributes = $row->getAttributes();
            $status = (string) ($attributes['status'] ?? '');
            $bucket = match ($status) {
                SubscriptionStatus::Active->value => 'active',
                SubscriptionStatus::TrialActive->value => 'trial',
                SubscriptionStatus::TrialExpired->value, SubscriptionStatus::Expired->value => 'expired',
                SubscriptionStatus::Suspended->value => 'suspended',
                SubscriptionStatus::PastDue->value => 'past_due',
                SubscriptionStatus::PendingPayment->value => 'pending_payment',
                SubscriptionStatus::Cancelled->value => 'cancelled',
                default => null,
            };
            if ($bucket !== null) {
                $counts[$bucket] += (int) ($attributes['aggregate'] ?? 0);
            }
        }
        $withSubscription = (int) $this->currentSubscriptions()->count();
        $counts['none'] = max(0, Company::query()->count() - $withSubscription);

        return $counts;
    }

    /**
     * @return array<string, mixed>
     */
    private function upcomingExpirations(): array
    {
        $until = now()->addDays(30);
        $rows = $this->currentSubscriptions()
            ->with('plan:id,name')
            ->where(function ($query) use ($until): void {
                $query->where(function ($active) use ($until): void {
                    $active->where('saas_subscriptions.status', SubscriptionStatus::Active->value)
                        ->whereBetween('saas_subscriptions.current_period_end', [now(), $until]);
                })->orWhere(function ($trial) use ($until): void {
                    $trial->where('saas_subscriptions.status', SubscriptionStatus::TrialActive->value)
                        ->whereBetween('saas_subscriptions.trial_ends_at', [now(), $until]);
                });
            })
            ->orderBy('saas_subscriptions.current_period_end')
            ->limit(20)
            ->get(['saas_subscriptions.*']);

        $names = Company::query()->whereIn('id', $rows->pluck('company_id'))->pluck('name', 'id');

        return [
            'within_days' => 30,
            'count' => $rows->count(),
            'rows' => $rows->map(function (SaasSubscription $row) use ($names): array {
                $trial = $row->status === SubscriptionStatus::TrialActive;

                return [
                    'company_id' => $row->company_id,
                    'company_name' => $names[$row->company_id] ?? null,
                    'subscription_id' => $row->id,
                    'plan_name' => $row->plan?->name,
                    'kind' => $trial ? 'trial_expiry' : 'period_expiry',
                    'ends_at' => ($trial ? $row->trial_ends_at : $row->current_period_end)?->toIso8601String(),
                    'automatic_renewal' => false,
                ];
            })->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function growth(Carbon $from, Carbon $to): array
    {
        $rows = $this->currentSubscriptions()
            ->whereNotNull('saas_subscriptions.started_at')
            ->whereBetween('saas_subscriptions.started_at', [$from, $to])
            ->selectRaw("DATE_FORMAT(saas_subscriptions.started_at, '%Y-%m') as month_key, COUNT(*) as aggregate")
            ->groupBy('month_key')
            ->pluck('aggregate', 'month_key');

        $points = [];
        $cursor = $from->copy()->startOfMonth();
        $end = $to->copy()->startOfMonth();
        while ($cursor->lessThanOrEqualTo($end)) {
            $key = $cursor->format('Y-m');
            $points[] = ['month' => $key, 'count' => (int) ($rows[$key] ?? 0)];
            $cursor->addMonth();
        }
        $hasActivity = collect($points)->contains(fn (array $point): bool => $point['count'] > 0);

        return [
            'basis' => 'current_subscriptions_started_at',
            'available' => true,
            'has_activity' => $hasActivity,
            'points' => $points,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function revenue(): array
    {
        $active = $this->currentSubscriptions()
            ->where('saas_subscriptions.status', SubscriptionStatus::Active->value)
            ->get(['saas_subscriptions.currency', 'saas_subscriptions.price_snapshot', 'saas_subscriptions.billing_interval']);

        $mrr = [];
        $excluded = 0;
        foreach ($active as $row) {
            $interval = $row->billing_interval instanceof BillingInterval
                ? $row->billing_interval->value
                : $row->billing_interval;
            if ($row->price_snapshot === null || $interval === null) {
                $excluded++;

                continue;
            }
            $amount = $interval === 'yearly'
                ? Money::divide((string) $row->price_snapshot, '12')
                : Money::normalize((string) $row->price_snapshot);
            $currency = (string) $row->currency;
            $mrr[$currency] = Money::add($mrr[$currency] ?? '0.00', $amount);
        }

        return [
            'definition' => 'Contracted MRR sums price snapshots of the current active subscription. Yearly snapshots are divided by 12 with half-up decimal rounding. Trials, expired, suspended, cancelled, past-due, and pending-payment rows are excluded. Verified payments exclude provider test. Currencies are not converted.',
            'excluded_unpriced_active' => $excluded,
            'contracted_mrr' => $this->moneyRows($mrr),
            'verified_payments' => $this->paymentTotals(verifiedOnly: true, synthetic: false),
            'failed_payments' => $this->paymentTotals(verifiedOnly: false, synthetic: false, failedOnly: true),
            'synthetic_payments' => $this->paymentTotals(verifiedOnly: false, synthetic: true),
            'pending_invoices' => $this->invoiceTotals(['draft', 'issued']),
            'outstanding_invoices' => $this->invoiceTotals(['issued']),
        ];
    }

    /**
     * @param  array<string, string>  $amounts
     * @return list<array{currency: string, amount: string}>
     */
    private function moneyRows(array $amounts): array
    {
        $rows = [];
        foreach ($amounts as $currency => $amount) {
            $rows[] = ['currency' => $currency, 'amount' => $amount];
        }

        return $rows;
    }

    /**
     * @return list<array{currency: string, amount: string}>
     */
    private function paymentTotals(bool $verifiedOnly, bool $synthetic, bool $failedOnly = false): array
    {
        $query = SaasPaymentAttempt::query()->withoutGlobalScope('company');
        if ($synthetic) {
            $query->whereRaw('LOWER(provider) = ?', ['test']);
        } else {
            $query->whereRaw('LOWER(provider) <> ?', ['test']);
        }
        if ($verifiedOnly) {
            $query->where('status', 'verified');
        }
        if ($failedOnly) {
            $query->where('status', 'failed');
        }

        return $this->sumMoney($query, 'amount');
    }

    /**
     * @param  list<string>  $statuses
     * @return list<array{currency: string, amount: string}>
     */
    private function invoiceTotals(array $statuses): array
    {
        $query = SaasInvoice::query()->withoutGlobalScope('company')->whereIn('status', $statuses)->whereNull('paid_at');

        return $this->sumMoney($query, 'total');
    }

    /**
     * @return list<array{currency: string, amount: string}>
     */
    private function sumMoney(Builder $query, string $column): array
    {
        $amounts = [];
        foreach ($query->get(['currency', $column]) as $row) {
            $attributes = $row->getAttributes();
            $currency = (string) ($attributes['currency'] ?? '');
            $amounts[$currency] = Money::add($amounts[$currency] ?? '0.00', (string) ($attributes[$column] ?? '0'));
        }

        return $this->moneyRows($amounts);
    }
}
