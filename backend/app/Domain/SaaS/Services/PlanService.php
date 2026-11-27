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
            $featureCodes = $this->features->assertEntitlementSafe(
                array_values($data['feature_codes'] ?? []),
            );

            $next = ((int) SaasPlanVersion::query()->where('saas_plan_id', $plan->id)->max('version_number')) + 1;
            SaasPlanVersion::query()
                ->where('saas_plan_id', $plan->id)
                ->where('is_current', true)
                ->update(['is_current' => false, 'effective_to' => now()]);

            $monthly = isset($data['price_monthly']) ? Money::normalize((string) $data['price_monthly']) : null;
            $yearly = isset($data['price_yearly']) ? Money::normalize((string) $data['price_yearly']) : null;

            $version = SaasPlanVersion::query()->create([
                'saas_plan_id' => $plan->id,
                'version_number' => $next,
                'currency' => strtoupper((string) ($data['currency'] ?? config('saas.default_currency'))),
                'price_monthly' => $monthly,
                'price_yearly' => $yearly,
                'trial_enabled' => (bool) ($data['trial_enabled'] ?? false),
                'trial_days' => isset($data['trial_days']) ? (int) $data['trial_days'] : null,
                'limit_vehicles' => $data['limit_vehicles'] ?? null,
                'limit_drivers' => $data['limit_drivers'] ?? null,
                'limit_users' => $data['limit_users'] ?? null,
                'limit_storage_bytes' => $data['limit_storage_bytes'] ?? null,
                'feature_codes' => $featureCodes,
                'entitlement_snapshot' => [
                    'feature_codes' => $featureCodes,
                    'limits' => [
                        'vehicles' => $data['limit_vehicles'] ?? null,
                        'drivers' => $data['limit_drivers'] ?? null,
                        'users' => $data['limit_users'] ?? null,
                        'storage_bytes' => $data['limit_storage_bytes'] ?? null,
                    ],
                    'trial_enabled' => (bool) ($data['trial_enabled'] ?? false),
                    'trial_days' => $data['trial_days'] ?? null,
                    'currency' => strtoupper((string) ($data['currency'] ?? config('saas.default_currency'))),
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
