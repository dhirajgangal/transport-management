<?php

namespace App\Domain\SaaS\Services;

use App\Domain\SaaS\Enums\PlanStatus;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\SaaS\Models\SaasPlan;
use App\Domain\SaaS\Models\SaasPlanVersion;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PlanService
{
    public function __construct(
        private readonly FeatureCatalogService $features,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createPlan(array $data, User $actor): SaasPlan
    {
        return DB::transaction(function () use ($data, $actor) {
            $plan = SaasPlan::query()->create([
                'code' => strtoupper((string) $data['code']),
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'status' => PlanStatus::Active,
                'sort_order' => (int) ($data['sort_order'] ?? 100),
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
            $this->auditLogger->log('saas.plan.created', $actor, null, $plan);

            if (! empty($data['version'])) {
                $this->createVersion($plan, $data['version'], $actor);
            }

            return $plan->fresh(['currentVersion']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updatePlan(SaasPlan $plan, array $data, User $actor): SaasPlan
    {
        if (isset($data['name'])) {
            $plan->name = $data['name'];
        }
        if (array_key_exists('description', $data)) {
            $plan->description = $data['description'];
        }
        if (isset($data['status'])) {
            $plan->status = PlanStatus::from((string) $data['status']);
        }
        if (isset($data['sort_order'])) {
            $plan->sort_order = (int) $data['sort_order'];
        }
        $plan->updated_by = $actor->id;
        $plan->save();
        $this->auditLogger->log('saas.plan.updated', $actor, null, $plan);

        return $plan->fresh(['currentVersion']);
    }

    /**
     * New version freezes pricing/entitlements. Existing subscriptions keep old version.
     *
     * @param  array<string, mixed>  $data
     */
    public function createVersion(SaasPlan $plan, array $data, User $actor): SaasPlanVersion
    {
        return DB::transaction(function () use ($plan, $data, $actor) {
            $current = SaasPlanVersion::query()
                ->where('saas_plan_id', $plan->id)
                ->where('is_current', true)
                ->first();

            $monthly = $this->price($data, 'price_monthly', $current?->price_monthly);
            $yearly = $this->price($data, 'price_yearly', $current?->price_yearly);
            $currency = $this->currency($data, $current?->currency);
            $vehicles = $this->limitValue($data, 'limit_vehicles', $current?->limit_vehicles);
            $drivers = $this->limitValue($data, 'limit_drivers', $current?->limit_drivers);
            $users = $this->limitValue($data, 'limit_users', $current?->limit_users);
            $storage = $this->limitValue($data, 'limit_storage_bytes', $current?->limit_storage_bytes);
            $trialEnabled = array_key_exists('trial_enabled', $data)
                ? (bool) $data['trial_enabled']
                : (bool) ($current?->trial_enabled ?? false);
            $trialDays = array_key_exists('trial_days', $data)
                ? $this->nullableInt($data['trial_days'])
                : $current?->trial_days;
            if (! $trialEnabled) {
                $trialDays = null;
            }
            if ($trialEnabled && ($trialDays === null || $trialDays < 1)) {
                throw ValidationException::withMessages([
                    'trial_days' => ['Trial days are required when a trial is enabled.'],
                ]);
            }
            $featureSource = array_key_exists('feature_codes', $data)
                ? ($data['feature_codes'] ?? [])
                : ($current?->feature_codes ?? []);
            $featureCodes = $this->features->assertEntitlementSafe(array_values($featureSource));

            $next = ((int) SaasPlanVersion::query()->where('saas_plan_id', $plan->id)->max('version_number')) + 1;
            SaasPlanVersion::query()
                ->where('saas_plan_id', $plan->id)
                ->where('is_current', true)
                ->update(['is_current' => false, 'effective_to' => now()]);

            $version = SaasPlanVersion::query()->create([
                'saas_plan_id' => $plan->id,
                'version_number' => $next,
                'currency' => $currency,
                'price_monthly' => $monthly,
                'price_yearly' => $yearly,
                'trial_enabled' => $trialEnabled,
                'trial_days' => $trialDays,
                'limit_vehicles' => $vehicles,
                'limit_drivers' => $drivers,
                'limit_users' => $users,
                'limit_storage_bytes' => $storage,
                'feature_codes' => $featureCodes,
                'entitlement_snapshot' => [
                    'feature_codes' => $featureCodes,
                    'limits' => [
                        'vehicles' => $vehicles,
                        'drivers' => $drivers,
                        'users' => $users,
                        'storage_bytes' => $storage,
                    ],
                    'trial_enabled' => $trialEnabled,
                    'trial_days' => $trialDays,
                    'currency' => $currency,
                    'price_monthly' => $monthly,
                    'price_yearly' => $yearly,
                ],
                'effective_from' => now(),
                'is_current' => true,
                'created_by' => $actor->id,
            ]);

            $this->auditLogger->log('saas.plan_version.created', $actor, null, $version, [
                'plan_id' => $plan->id,
                'version_number' => $next,
            ]);

            return $version;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function price(array $data, string $key, ?string $fallback): ?string
    {
        if (! array_key_exists($key, $data) || $data[$key] === null || $data[$key] === '') {
            return array_key_exists($key, $data) ? null : $fallback;
        }

        return Money::normalize((string) $data[$key]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function currency(array $data, ?string $fallback): string
    {
        if (! array_key_exists('currency', $data) || $data['currency'] === null || $data['currency'] === '') {
            return strtoupper((string) ($fallback ?: config('saas.default_currency')));
        }

        return strtoupper((string) $data['currency']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function limitValue(array $data, string $key, ?int $fallback): ?int
    {
        if (! array_key_exists($key, $data)) {
            return $fallback;
        }

        return $this->nullableInt($data[$key]);
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    public function requireActiveCurrentVersion(int $planId): SaasPlanVersion
    {
        $plan = SaasPlan::query()->whereKey($planId)->firstOrFail();
        if ($plan->status !== PlanStatus::Active) {
            throw new SaaSException('Plan is archived.', 'saas_plan_archived', 422);
        }
        $version = SaasPlanVersion::query()
            ->where('saas_plan_id', $plan->id)
            ->where('is_current', true)
            ->first();
        if ($version === null) {
            throw new SaaSException('Plan has no current version.', 'saas_plan_version_missing', 422);
        }

        return $version;
    }
}
