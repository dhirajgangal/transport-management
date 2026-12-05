<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Fleet\Models\Partner;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $company_id
 * @property int $distribution_stage_id
 * @property int $partner_id
 * @property int $sort_order
 * @property string|null $percentage
 */
class DistributionStageMember extends CompanyScopedModel
{
    protected $fillable = [
        'company_id',
        'distribution_stage_id',
        'partner_id',
        'sort_order',
        'percentage',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'percentage' => 'decimal:6',
        ];
    }

    /** @return BelongsTo<DistributionStage, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(DistributionStage::class, 'distribution_stage_id');
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class)->withTrashed();
    }
}
