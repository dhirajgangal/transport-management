<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Fleet\Models\Partner;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $company_id
 * @property int $distribution_run_id
 * @property int $stage_sort_order
 * @property string $stage_key
 * @property string $stage_name
 * @property string $line_type
 * @property string $calculation_basis
 * @property string $basis_amount
 * @property int $partner_id
 * @property int $member_sort_order
 * @property string|null $percentage
 * @property string $amount
 * @property bool $is_rounding_adjustment
 */
class DistributionRunItem extends CompanyScopedModel
{
    protected $fillable = [
        'company_id',
        'distribution_run_id',
        'stage_sort_order',
        'stage_key',
        'stage_name',
        'line_type',
        'calculation_basis',
        'basis_amount',
        'partner_id',
        'member_sort_order',
        'percentage',
        'amount',
        'is_rounding_adjustment',
    ];

    protected function casts(): array
    {
        return [
            'stage_sort_order' => 'integer',
            'member_sort_order' => 'integer',
            'basis_amount' => 'decimal:2',
            'percentage' => 'decimal:6',
            'amount' => 'decimal:2',
            'is_rounding_adjustment' => 'boolean',
        ];
    }

    /** @return BelongsTo<DistributionRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(DistributionRun::class, 'distribution_run_id');
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class)->withTrashed();
    }
}
