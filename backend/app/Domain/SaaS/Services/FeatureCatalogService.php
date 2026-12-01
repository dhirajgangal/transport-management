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
            SaasFeature::query()->firstOrCreate(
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
                'sort_order' => $f->sort_order,
                'operational' => $f->availability !== FeatureAvailability::Planned && $f->is_active,
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function upsert(array $data, User $actor): SaasFeature
    {
        $code = (string) $data['code'];
        $defined = $this->defined($code);
        if ($defined === null) {
            throw new SaaSException("Unknown feature code: {$code}", 'saas_feature_unknown', 422, ['feature_code' => $code]);
        }
        $availability = FeatureAvailability::from($defined['availability']);
        if (isset($data['availability']) && (string) $data['availability'] !== $availability->value) {
            throw new SaaSException(
                "Feature {$code} keeps its engineering availability.",
                'saas_feature_not_operational',
                422,
                ['feature_code' => $code, 'availability' => $availability->value],
            );
        }
        $existing = SaasFeature::query()->where('code', $code)->first();
        $attributes = [
            'name' => $data['name'],
            'description' => array_key_exists('description', $data) ? $data['description'] : $existing?->description,
            'module_group' => array_key_exists('module_group', $data) ? $data['module_group'] : $existing?->module_group,
            'availability' => $availability,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : ($existing?->is_active ?? true),
            'sort_order' => (int) ($data['sort_order'] ?? $existing?->sort_order ?? $defined['sort_order']),
        ];
        $feature = $existing ?? new SaasFeature(['code' => $code]);
        $feature->fill($attributes);
        if (array_key_exists('meta', $data)) {
            $feature->meta = $data['meta'];
        }
        $feature->save();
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
     * @return array{code: string, name: string, module_group: string, availability: string, sort_order: int}|null
     */
    private function defined(string $code): ?array
    {
        foreach (FeatureCatalogDefinition::defaults() as $row) {
            if ($row['code'] === $code) {
                return $row;
            }
        }

        return null;
    }

    private function catalogAvailability(string $code): ?FeatureAvailability
    {
        $row = $this->defined($code);

        return $row === null ? null : FeatureAvailability::from($row['availability']);
    }
}
