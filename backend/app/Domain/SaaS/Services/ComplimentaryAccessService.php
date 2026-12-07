<?php

namespace App\Domain\SaaS\Services;

use App\Domain\SaaS\Enums\BillingInterval;
use App\Domain\SaaS\Enums\FeatureAvailability;
use App\Domain\SaaS\Enums\PlanStatus;
use App\Domain\SaaS\Enums\SubscriptionStatus;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\SaaS\Models\SaasFeature;
use App\Domain\SaaS\Models\SaasInvoice;
use App\Domain\SaaS\Models\SaasPlan;
use App\Domain\SaaS\Models\SaasPlanVersion;
use App\Domain\SaaS\Models\SaasSubscription;
use App\Domain\SaaS\Support\FeatureCatalogDefinition;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Platform-granted free access for one company.
 *
 * It is an ordinary `active` subscription row marked complimentary, with its own feature and limit
 * snapshot and no price or billing cycle, so the existing entitlement engine enforces it. A temporary
 * grant uses the period end; a lifetime grant has none, so nothing expires it. Earlier subscriptions,
 * invoices and payments are never changed except to close the row that the grant replaces.
 *
 * Callers set the tenant context to the company before calling a write method.
 */
final class ComplimentaryAccessService
{
    /** System plan that labels a grant made without choosing a commercial plan. Archived: never sold. */
    public const SYSTEM_PLAN_CODE = 'COMPLIMENTARY';

    /** Non-production capability, left out of "all features". */
    private const NOT_IN_ALL = ['fastag.sync.synthetic'];

    private const RESOURCES = ['vehicles', 'drivers', 'users', 'storage_bytes'];

    public function __construct(
        private readonly PlanService $plans,
        private readonly FeatureCatalogService $features,
        private readonly SubscriptionLifecycleService $lifecycle,
        private readonly BillingService $billing,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Features a complimentary grant may include: active catalog entries that are built, never planned ones.
     *
     * @return list<array{code: string, name: string, module_group: string|null, in_all: bool}>
     */
    public function approvedFeatures(): array
    {
        $this->features->seedDefaults();
        $built = [];
        foreach (FeatureCatalogDefinition::defaults() as $row) {
            if ($row['availability'] !== FeatureAvailability::Planned->value) {
                $built[] = $row['code'];
            }
        }

        return SaasFeature::query()
            ->whereIn('code', $built)
            ->where('is_active', true)
            ->where('availability', '!=', FeatureAvailability::Planned->value)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (SaasFeature $f): array => [
                'code' => $f->code,
                'name' => $f->name,
                'module_group' => $f->module_group,
                'in_all' => ! in_array($f->code, self::NOT_IN_ALL, true),
            ])
            ->values()
            ->all();
    }

    /**
     * Grant free access, replacing whatever open subscription (trial, paid, pending) the company has.
     *
     * @param  array<string, mixed>  $data
     */
    public function grant(int $companyId, array $data, User $actor): SaasSubscription
    {
        return DB::transaction(function () use ($companyId, $data, $actor) {
            $company = Company::query()->whereKey($companyId)->lockForUpdate()->firstOrFail();
            $this->features->seedDefaults();

            $open = SaasSubscription::query()
                ->withoutGlobalScope('company')
                ->where('company_id', $companyId)
                ->whereIn('status', SubscriptionStatus::openStatuses())
                ->lockForUpdate()
                ->get();
            if ($open->contains(fn (SaasSubscription $s) => $s->is_complimentary && $s->effectiveStatus() !== SubscriptionStatus::Expired)) {
                throw new SaaSException(
                    'This company already has free access. Extend it or manage its features and limits.',
                    'complimentary_already_active',
                    409,
                );
            }

            $planId = isset($data['plan_id']) ? (int) $data['plan_id'] : null;
            $version = $planId !== null ? $this->plans->requireActiveCurrentVersion($planId) : $this->systemVersion($actor);
            $featureCodes = $this->resolveFeatures($data, $planId !== null ? $version : null);
            $limits = $this->resolveLimits($data, $planId !== null ? $version->limitsArray() : null);
            $end = $this->resolveEnd($company, $data, now());
            $reason = (string) $data['reason'];

            $replaced = [];
            foreach ($open as $existing) {
                $replaced[] = ['subscription_id' => $existing->id, 'status' => $existing->status->value, 'was_complimentary' => $existing->is_complimentary];
                $this->close($existing, 'superseded_by_complimentary', $actor);
            }

            $now = now();
            $sub = SaasSubscription::query()->create([
                'company_id' => $companyId,
                'saas_plan_id' => $version->saas_plan_id,
                'saas_plan_version_id' => $version->id,
                'status' => SubscriptionStatus::Active,
                'is_complimentary' => true,
                'complimentary_reason' => $reason,
                'currency' => $version->currency,
                'entitlement_snapshot' => $this->snapshot($featureCodes, $limits),
                'limits_snapshot' => $limits,
                'started_at' => $now,
                'current_period_start' => $now,
                'current_period_end' => $end,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $company->forceFill([
                'subscription_enforcement' => true,
                'subscription_onboarded_at' => $company->subscription_onboarded_at ?? $now,
            ])->save();

            $this->note($sub, 'complimentary.granted', null, $actor, [
                'reason' => $reason,
                'lifetime' => $end === null,
                'ends_at' => $end?->toIso8601String(),
                'feature_codes' => $featureCodes,
                'limits' => $limits,
                'replaced' => $replaced,
            ]);

            return $sub->fresh(['plan', 'planVersion']);
        });
    }

    /**
     * Move the end date later, or make the access lifetime. An expired grant starts again.
     *
     * @param  array<string, mixed>  $data
     */
    public function extend(int $companyId, array $data, User $actor): SaasSubscription
    {
        return DB::transaction(function () use ($companyId, $data, $actor) {
            [$company, $sub] = $this->lockCurrent($companyId, [SubscriptionStatus::Active, SubscriptionStatus::Expired]);
            if ($sub->isLifetime()) {
                throw new SaaSException('This access has no end date to extend.', 'complimentary_already_lifetime', 422);
            }
            $previousEnd = $sub->current_period_end;
            $base = $previousEnd !== null && $previousEnd->isFuture() ? $previousEnd : now();
            $end = $this->resolveEnd($company, $data, $base);
            if ($end !== null && $end->lessThanOrEqualTo($base)) {
                throw ValidationException::withMessages(['expires_on' => ['Choose a date after the current end date.']]);
            }

            $from = $sub->status->value;
            $sub->forceFill([
                'status' => SubscriptionStatus::Active,
                'current_period_end' => $end,
                'expired_at' => null,
                'updated_by' => $actor->id,
            ])->save();
            $this->note($sub, 'complimentary.extended', $from, $actor, [
                'reason' => (string) $data['reason'],
                'lifetime' => $end === null,
                'previous_ends_at' => $previousEnd?->toIso8601String(),
                'ends_at' => $end?->toIso8601String(),
            ]);

            return $sub->fresh(['plan', 'planVersion']);
        });
    }

    /**
     * Change which features and limits this company's free access has. Existing records are kept
     * even when a new limit is below current usage; only further creation is refused.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateEntitlements(int $companyId, array $data, User $actor): SaasSubscription
    {
        return DB::transaction(function () use ($companyId, $data, $actor) {
            [, $sub] = $this->lockCurrent($companyId, [SubscriptionStatus::Active, SubscriptionStatus::Suspended]);
            if ($sub->effectiveStatus() === SubscriptionStatus::Expired) {
                throw new SaaSException('This free access has ended. Extend it first.', 'complimentary_not_active', 409);
            }
            $this->features->seedDefaults();

            $before = [
                'feature_codes' => $sub->entitlement_snapshot['feature_codes'] ?? [],
                'limits' => $sub->limits_snapshot,
            ];
            $featureCodes = ! empty($data['all_features']) || array_key_exists('feature_codes', $data)
                ? $this->resolveFeatures($data, null, $before['feature_codes'])
                : $before['feature_codes'];
            $limits = $this->resolveLimits($data, $sub->limits_snapshot);

            $sub->forceFill([
                'entitlement_snapshot' => $this->snapshot($featureCodes, $limits),
                'limits_snapshot' => $limits,
                'updated_by' => $actor->id,
            ])->save();
            $this->note($sub, 'complimentary.updated', $sub->status->value, $actor, [
                'reason' => (string) $data['reason'],
                'before' => $before,
                'after' => ['feature_codes' => $featureCodes, 'limits' => $limits],
            ]);

            return $sub->fresh(['plan', 'planVersion']);
        });
    }

    /** End the free access now. The company can read its data but creates nothing until it has a plan again. */
    public function revoke(int $companyId, string $reason, User $actor): SaasSubscription
    {
        return DB::transaction(function () use ($companyId, $reason, $actor) {
            [, $sub] = $this->lockCurrent($companyId, [SubscriptionStatus::Active, SubscriptionStatus::Suspended]);
            $from = $sub->status->value;
            $sub->forceFill([
                'status' => SubscriptionStatus::Cancelled,
                'cancelled_at' => now(),
                'cancel_reason' => 'complimentary_revoked',
                'updated_by' => $actor->id,
            ])->save();
            $this->note($sub, 'complimentary.revoked', $from, $actor, ['reason' => $reason]);

            return $sub->fresh(['plan', 'planVersion']);
        });
    }

    /**
     * Replace free access with a paid plan and issue its invoice. With a received payment reference the
     * paid plan starts at once; without one it waits for payment, as any assigned paid plan does.
     *
     * @return array{subscription: SaasSubscription, invoice: SaasInvoice}
     */
    public function convertToPaid(
        int $companyId,
        int $planId,
        BillingInterval $interval,
        string $reason,
        ?string $paymentReference,
        User $actor,
    ): array {
        return DB::transaction(function () use ($companyId, $planId, $interval, $reason, $paymentReference, $actor) {
            [, $free] = $this->lockCurrent($companyId, [SubscriptionStatus::Active, SubscriptionStatus::Suspended, SubscriptionStatus::Expired]);
            $from = $free->status->value;
            $this->close($free, 'superseded_by_paid', $actor);

            $paid = $this->lifecycle->beginCheckout($companyId, $planId, $interval, $actor);
            $this->note($free, 'complimentary.converted_to_paid', $from, $actor, [
                'reason' => $reason,
                'paid_subscription_id' => $paid->id,
                'payment_received' => $paymentReference !== null,
            ]);

            $invoice = $this->billing->issueInvoiceForSubscription($paid, $actor);
            if ($paymentReference !== null) {
                $this->billing->recordManualPayment($invoice, $actor, $paymentReference);
                $paid = $this->lifecycle->activatePaid($paid, $actor);
            }

            return ['subscription' => $paid->fresh(['plan', 'planVersion']), 'invoice' => $invoice->fresh()];
        });
    }

    /**
     * Every complimentary subscription of the company with what was done to it, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function history(int $companyId): array
    {
        $subscriptions = SaasSubscription::query()
            ->withoutGlobalScope('company')
            ->where('company_id', $companyId)
            ->where('is_complimentary', true)
            ->with(['plan', 'events' => fn ($q) => $q->withoutGlobalScope('company')->orderByDesc('id')])
            ->orderByDesc('id')
            ->limit(50)
            ->get();
        $actors = User::query()
            ->whereIn('id', $subscriptions->flatMap(fn (SaasSubscription $s) => $s->events->pluck('actor_user_id'))->filter()->unique())
            ->pluck('name', 'id');

        return $subscriptions->map(fn (SaasSubscription $s): array => [
            'subscription_id' => $s->id,
            'status' => $s->effectiveStatus()->value,
            'access_type' => $s->accessType(),
            'lifetime' => $s->isLifetime(),
            'plan_name' => $s->plan?->name,
            'reason' => $s->complimentary_reason,
            'started_at' => $s->started_at?->toIso8601String(),
            'ends_at' => $s->current_period_end?->toIso8601String(),
            'feature_codes' => $s->entitlement_snapshot['feature_codes'] ?? [],
            'limits' => $s->limits_snapshot,
            'events' => $s->events->map(fn ($event): array => [
                'id' => $event->id,
                'event_type' => $event->event_type,
                'from_status' => $event->from_status,
                'to_status' => $event->to_status,
                'reason' => $event->payload['reason'] ?? null,
                'actor_name' => $actors[$event->actor_user_id] ?? null,
                'occurred_at' => Carbon::parse($event->occurred_at)->toIso8601String(),
            ])->values()->all(),
        ])->all();
    }

    /**
     * The company's newest subscription, which must be a complimentary one in an allowed state.
     *
     * @param  list<SubscriptionStatus>  $allowed
     * @return array{Company, SaasSubscription}
     */
    private function lockCurrent(int $companyId, array $allowed): array
    {
        $company = Company::query()->whereKey($companyId)->lockForUpdate()->firstOrFail();
        $sub = SaasSubscription::query()
            ->withoutGlobalScope('company')
            ->where('company_id', $companyId)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();
        if ($sub === null || ! $sub->is_complimentary || ! in_array($sub->status, $allowed, true)) {
            throw new SaaSException('This company has no free access that allows this action.', 'complimentary_not_active', 409);
        }

        return [$company, $sub];
    }

    /** Closes a replaced row without deleting it. A grant that already ran out is recorded as expired. */
    private function close(SaasSubscription $subscription, string $why, User $actor): void
    {
        $from = $subscription->status;
        if ($from === SubscriptionStatus::Expired) {
            return;
        }
        $ranOut = $subscription->effectiveStatus() === SubscriptionStatus::Expired;
        $to = $ranOut ? SubscriptionStatus::Expired : SubscriptionStatus::Cancelled;
        $subscription->forceFill($ranOut
            ? ['status' => $to, 'expired_at' => now(), 'updated_by' => $actor->id]
            : ['status' => $to, 'cancelled_at' => now(), 'cancel_reason' => $why, 'updated_by' => $actor->id])->save();
        $this->lifecycle->recordEvent($subscription, 'subscription.superseded', $from->value, $to->value, $actor);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function note(SaasSubscription $sub, string $event, ?string $from, User $actor, array $payload): void
    {
        $this->lifecycle->recordEvent($sub, $event, $from, $sub->status->value, $actor, $payload);
        $this->auditLogger->log('saas.'.$event, $actor, $sub->company_id, $sub, $payload);
    }

    /**
     * All approved features, an explicit list, or the chosen plan's features, in that order.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $held  codes the company already has, kept even if since switched off in the catalog
     * @return list<string>
     */
    private function resolveFeatures(array $data, ?SaasPlanVersion $plan, array $held = []): array
    {
        if (! empty($data['all_features'])) {
            return array_values(array_column(
                array_filter($this->approvedFeatures(), fn (array $f) => $f['in_all']),
                'code',
            ));
        }
        if (isset($data['feature_codes'])) {
            $codes = array_values(array_unique($data['feature_codes']));
        } elseif ($plan !== null) {
            $codes = array_values($plan->feature_codes ?? []);
            $held = $codes;
        } else {
            throw ValidationException::withMessages(['feature_codes' => ['Choose a plan, all features, or at least one feature.']]);
        }
        $this->features->assertEntitlementSafe(array_values(array_diff($codes, $held)));

        return $codes;
    }

    /**
     * Each resource: a number, or null for unlimited. A resource that is not sent keeps the fallback.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $fallback
     * @return array{vehicles: int|null, drivers: int|null, users: int|null, storage_bytes: int|null}
     */
    private function resolveLimits(array $data, ?array $fallback): array
    {
        $given = is_array($data['limits'] ?? null) ? $data['limits'] : [];
        $limits = ['vehicles' => null, 'drivers' => null, 'users' => null, 'storage_bytes' => null];
        foreach (self::RESOURCES as $resource) {
            $value = array_key_exists($resource, $given) ? $given[$resource] : ($fallback[$resource] ?? null);
            $limits[$resource] = $value === null ? null : (int) $value;
        }

        return $limits;
    }

    /**
     * Exactly one of lifetime, expires_on (last day of access, company time) or duration_days.
     *
     * @param  array<string, mixed>  $data
     */
    private function resolveEnd(Company $company, array $data, Carbon $base): ?Carbon
    {
        $chosen = (int) ! empty($data['lifetime']) + (int) ! empty($data['expires_on']) + (int) ! empty($data['duration_days']);
        if ($chosen !== 1) {
            throw ValidationException::withMessages(['expires_on' => ['Choose lifetime, an end date, or a number of days.']]);
        }
        if (! empty($data['lifetime'])) {
            return null;
        }
        if (! empty($data['duration_days'])) {
            return $base->copy()->addDays((int) $data['duration_days']);
        }
        $zone = (string) ($company->getAttribute('timezone') ?: 'Asia/Kolkata');
        $end = Carbon::createFromFormat('!Y-m-d', (string) $data['expires_on'], $zone)?->endOfDay()->utc();
        if ($end === null || $end->isPast()) {
            throw ValidationException::withMessages(['expires_on' => ['The end date must be today or later.']]);
        }

        return $end;
    }

    /**
     * @param  list<string>  $featureCodes
     * @param  array<string, int|null>  $limits
     * @return array<string, mixed>
     */
    private function snapshot(array $featureCodes, array $limits): array
    {
        return ['feature_codes' => $featureCodes, 'limits' => $limits, 'complimentary' => true];
    }

    private function systemVersion(User $actor): SaasPlanVersion
    {
        $plan = SaasPlan::query()->firstOrCreate(
            ['code' => self::SYSTEM_PLAN_CODE],
            [
                'name' => 'Complimentary access',
                'description' => 'System label for free access granted without a commercial plan. Not for sale.',
                'status' => PlanStatus::Archived,
                'sort_order' => 900,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ],
        );

        return SaasPlanVersion::query()->where('saas_plan_id', $plan->id)->where('is_current', true)->first()
            ?? $this->plans->createVersion($plan, ['feature_codes' => [], 'trial_enabled' => false], $actor);
    }
}
