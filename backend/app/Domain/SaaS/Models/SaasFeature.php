<?php

namespace App\Domain\SaaS\Models;

use App\Domain\SaaS\Enums\FeatureAvailability;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property FeatureAvailability $availability
 * @property bool $is_active
 * @property array<string, mixed>|null $meta
 */
class SaasFeature extends Model
{
    protected $table = 'saas_feature_catalog';

    protected $fillable = [
        'code', 'name', 'description', 'module_group', 'availability', 'is_active', 'sort_order', 'meta',
    ];

    protected function casts(): array
    {
        return [
            'availability' => FeatureAvailability::class,
            'is_active' => 'boolean',
            'meta' => 'array',
            'sort_order' => 'integer',
        ];
    }
}
