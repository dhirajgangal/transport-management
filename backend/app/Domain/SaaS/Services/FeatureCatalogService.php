<?php

namespace App\Domain\SaaS\Services;

use App\Domain\SaaS\Enums\FeatureAvailability;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\SaaS\Models\SaasFeature;
use App\Domain\SaaS\Support\FeatureCatalogDefinition;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;

final class FeatureCatalogService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function seedDefaults(): void
    {
        foreach (FeatureCatalogDefinition::defaults() as $row) {
            SaasFeature::query()->updateOrCreate(
                ['code' => $row['code']],
                [
                    'name' => $row['name'],
                    'module_group' => $row['module_group'],
                    'availability' => $row['availability'],
                    'is_active' => true,
                    'sort_order' => $row['sort_order'],
                ],
            );
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        return SaasFeature::query()
            ->orderBy('sort_order')
            ->get()
            ->map(fn (SaasFeature $f) => [
                'code' => $f->code,
                'name' => $f->name,
                'description' => $f->description,
                'module_group' => $f->module_group,
                'availability' => $f->availability->value,
                'is_active' => $f->is_active,
                'operational' => $f->availability !== FeatureAvailability::Planned && $f->is_active,
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function upsert(array $data, User $actor): SaasFeature
    {
        $availability = FeatureAvailability::from((string) $data['availability']);
        $this->assertCatalogAvailabilityLocked((string) $data['code'], $availability);
        $feature = SaasFeature::query()->updateOrCreate(
            ['code' => $data['code']],
            [
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'module_group' => $data['module_group'] ?? null,
                'availability' => $availability,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'sort_order' => (int) ($data['sort_order'] ?? 100),
                'meta' => $data['meta'] ?? null,
            ],
        );
        $this->auditLogger->log('saas.feature.upserted', $actor, null, $feature);

        return $feature;
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    public function assertEntitlementSafe(array $codes): array
    {
        $unique = array_values(array_unique($codes));
        foreach ($unique as $code) {
            $catalogAvailability = $this->catalogAvailability($code);
            if ($catalogAvailability === FeatureAvailability::Planned) {
                throw new SaaSException(
                    "Feature {$code} is planned in the product catalog and cannot be granted as an operational entitlement.",
                    'saas_feature_not_operational',
                    422,
                    ['feature_code' => $code, 'availability' => 'planned', 'source' => 'catalog'],
                );
            }
            $feature = SaasFeature::query()->where('code', $code)->where('is_active', true)->first();
            if ($feature === null) {
                throw new SaaSException("Unknown feature code: {$code}", 'saas_feature_unknown', 422);
            }
            if ($feature->availability === FeatureAvailability::Planned) {
                throw new SaaSException(
                    "Feature {$code} is planned and cannot be granted as operational entitlement.",
                    'saas_feature_not_operational',
                    422,
                    ['feature_code' => $code, 'availability' => 'planned'],
                );
            }
        }

        return $unique;
    }

    /**
     * Catalog-planned codes stay planned. A database edit must not make a live product out of them.
     */
    private function assertCatalogAvailabilityLocked(string $code, FeatureAvailability $requested): void
    {
        $catalog = $this->catalogAvailability($code);
        if ($catalog === FeatureAvailability::Planned && $requested !== FeatureAvailability::Planned) {
            throw new SaaSException(
                "Feature {$code} is planned and cannot be marked operational.",
                'saas_feature_not_operational',
                422,
                ['feature_code' => $code, 'availability' => 'planned', 'source' => 'catalog'],
            );
        }
    }

    private function catalogAvailability(string $code): ?FeatureAvailability
    {
        foreach (FeatureCatalogDefinition::defaults() as $row) {
            if ($row['code'] === $code) {
                return FeatureAvailability::from($row['availability']);
            }
        }

        return null;
    }
}
