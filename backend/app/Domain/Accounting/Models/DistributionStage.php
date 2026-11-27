<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\DistributionAllocationMethod;
use App\Domain\Accounting\Enums\DistributionCalculationBasis;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $company_id
 * @property int $distribution_scheme_version_id
 * @property int $sort_order
 * @property string $name
 * @property string $stage_key
 * @property DistributionCalculationBasis $calculation_basis
 * @property DistributionAllocationMethod $allocation_method
 * @property string $line_type
 * @property-read Collection<int, DistributionStageMember> $members
 */
class DistributionStage extends CompanyScopedModel
{
    protected $fillable = [
        'company_id',
        'distribution_scheme_version_id',
        'sort_order',
        'name',
        'stage_key',
        'calculation_basis',
        'allocation_method',
        'line_type',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'calculation_basis' => DistributionCalculationBasis::class,
            'allocation_method' => DistributionAllocationMethod::class,
        ];
    }

    /** @return BelongsTo<DistributionSchemeVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(DistributionSchemeVersion::class, 'distribution_scheme_version_id');
    }

    /** @return HasMany<DistributionStageMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(DistributionStageMember::class)->orderBy('sort_order');
    }
}
