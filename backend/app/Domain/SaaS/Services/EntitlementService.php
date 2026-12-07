<?php

namespace App\Domain\SaaS\Services;

use App\Domain\SaaS\Enums\FeatureAvailability;
use App\Domain\SaaS\Enums\SubscriptionStatus;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\SaaS\Models\SaasFeature;
use App\Domain\SaaS\Models\SaasSubscription;
use App\Domain\SaaS\Support\FeatureCatalogDefinition;
use App\Domain\Tenancy\Models\Company;

final class EntitlementService
{
    public function __construct(private readonly UsageLimitService $usage) {}

    public function snapshot(int $companyId): EntitlementSnapshot
    {
        $company = Company::query()->whereKey($companyId)->firstOrFail();
        $usage = $this->usage->currentUsage($companyId);

        if (! $company->subscription_enforcement) {
            return new EntitlementSnapshot(
                mode: 'compatibility_open',
                allowsOperationalAccess: true,
                status: null,
                subscriptionId: null,
                planVersionId: null,
                featureCodes: [],
                limits: ['vehicles' => null, 'drivers' => null, 'users' => null, 'storage_bytes' => null],
                usage: $usage,
                policies: [
                    'compatibility_open_without_enforcement' => true,
                    'onboarding_required' => $company->subscription_onboarded_at === null,
                    'grace_period_enabled' => false,
                    'note' => 'Company not under subscription enforcement; migration/onboarding pending.',
                ],
            );
        }

        $sub = SaasSubscription::query()
            ->withoutGlobalScope('company')
            ->where('company_id', $companyId)
            ->whereIn('status', SubscriptionStatus::openStatuses())
            ->orderByDesc('id')
            ->first();

        if ($sub === null) {
            $sub = SaasSubscription::query()
                ->withoutGlobalScope('company')
                ->where('company_id', $companyId)
                ->orderByDesc('id')
                ->first();
        }

        if ($sub === null) {
            return new EntitlementSnapshot(
                mode: 'enforced',
                allowsOperationalAccess: false,
                status: null,
                subscriptionId: null,
                planVersionId: null,
                featureCodes: [],
                limits: ['vehicles' => null, 'drivers' => null, 'users' => null, 'storage_bytes' => null],
                usage: $usage,
                policies: ['grace_period_enabled' => false],
                denyCode: 'subscription_missing',
                denyMessage: 'No subscription assigned while enforcement is enabled.',
            );
        }

        return EntitlementSnapshot::fromSubscription($sub, $usage);
    }

    public function assertOperationalAccess(int $companyId): EntitlementSnapshot
    {
        $snap = $this->snapshot($companyId);
        if (! $snap->allowsOperationalAccess) {
            throw new SaaSException(
                $snap->denyMessage ?? 'Subscription inactive.',
                $snap->denyCode ?? 'subscription_inactive',
                403,
                $snap->toArray(),
            );
        }

        return $snap;
    }

    public function assertFeature(int $companyId, string $featureCode): EntitlementSnapshot
    {
        // Implementation/availability checks always apply — compatibility mode must not
        // bypass planned-feature gates, tenant isolation, or role permissions.
        $availability = $this->resolveFeatureAvailability($featureCode);
        if ($availability === null) {
            throw new SaaSException(
                'Feature is not available.',
                'saas_feature_unavailable',
                403,
                ['feature_code' => $featureCode],
            );
        }
        if ($availability === FeatureAvailability::Planned) {
            throw new SaaSException(
                'Feature is planned and not operational.',
                'saas_feature_not_operational',
                403,
                ['feature_code' => $featureCode, 'availability' => 'planned'],
            );
        }

        $snap = $this->assertOperationalAccess($companyId);
        if ($snap->mode === 'compatibility_open') {
            return $snap;
        }

        if (! $snap->hasFeature($featureCode)) {
            throw new SaaSException(
                'Feature not included in current subscription.',
                'subscription_feature_denied',
                403,
                ['feature_code' => $featureCode],
            );
        }

        return $snap;
    }

    /**
     * At least one of the features. A locked subscription passes: it is refused or allowed by the
     * lock rules, not by the feature list.
     *
     * @param  non-empty-list<string>  $featureCodes
     */
    public function assertAnyFeature(int $companyId, array $featureCodes): void
    {
        $snap = $this->snapshot($companyId);
        if ($snap->mode === 'compatibility_open' || ! $snap->allowsOperationalAccess) {
            return;
        }
        foreach ($featureCodes as $code) {
            if ($snap->hasFeature($code) && $this->resolveFeatureAvailability($code) !== FeatureAvailability::Planned) {
                return;
            }
        }

        throw new SaaSException(
            'Feature not included in current subscription.',
            'subscription_feature_denied',
            403,
            ['feature_code' => $featureCodes[0], 'feature_codes' => $featureCodes],
        );
    }

    /**
     * Prefer DB catalog row; fall back to code defaults so unseeded local DBs
     * still honor planned-vs-available gates without inventing entitlements.
     */
    private function resolveFeatureAvailability(string $featureCode): ?FeatureAvailability
    {
        $catalog = SaasFeature::query()->where('code', $featureCode)->first();
        if ($catalog !== null) {
            // Inactive blocks new plan grants. A subscription that already has the code keeps it.
            return $catalog->availability;
        }

        foreach (FeatureCatalogDefinition::defaults() as $row) {
            if ($row['code'] === $featureCode) {
                return FeatureAvailability::from($row['availability']);
            }
        }

        return null;
    }

    public function assertQuota(int $companyId, string $resource, int $delta = 1): EntitlementSnapshot
    {
        $snap = $this->assertOperationalAccess($companyId);
        if ($snap->mode === 'compatibility_open') {
            return $snap;
        }
        $this->usage->assertCanCreate($companyId, $resource, $snap->limits, $delta);

        return $snap;
    }
}
