<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Fleet\Enums\PartnershipStatus;
use App\Domain\Fleet\Enums\ShareType;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $company_id
 * @property int $vehicle_id
 * @property int $partner_id
 * @property string $share_percent
 * @property ShareType $share_type
 * @property Carbon $effective_from
 * @property Carbon|null $effective_to
 * @property PartnershipStatus $status
 * @property-read Partner|null $partner
 * @property-read Vehicle|null $vehicle
 */
class VehiclePartner extends CompanyScopedModel
{
    protected $fillable = [
        'company_id',
        'vehicle_id',
        'partner_id',
        'share_percent',
        'share_type',
        'effective_from',
        'effective_to',
        'status',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'share_percent' => 'decimal:2',
            'share_type' => ShareType::class,
            'effective_from' => 'date',
            'effective_to' => 'date',
            'status' => PartnershipStatus::class,
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class)->withTrashed();
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
