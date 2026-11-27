<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\DistributionPostingStatus;
use App\Domain\Accounting\Enums\DistributionRunStatus;
use App\Domain\Accounting\Enums\DistributionTargetType;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehicleGroup;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property string $uuid
 * @property string|null $client_uuid
 * @property int $distribution_scheme_id
 * @property int $distribution_scheme_version_id
 * @property DistributionTargetType $target_type
 * @property int|null $vehicle_id
 * @property int|null $vehicle_group_id
 * @property int|null $accounting_period_id
 * @property string|null $period_label
 * @property Carbon|null $result_date
 * @property string $input_distributable_amount
 * @property string $allocated_total_amount
 * @property string $rounding_adjustment_amount
 * @property DistributionRunStatus $status
 * @property DistributionPostingStatus $posting_status
 * @property array<string, mixed> $scheme_snapshot
 * @property array<string, mixed>|null $readiness
 * @property list<array<string, mixed>>|null $beneficiary_totals
 * @property Carbon|null $calculated_at
 * @property Carbon|null $snapshot_locked_at
 * @property int|null $snapshot_locked_by
 * @property int|null $journal_entry_id
 * @property string|null $posting_block_reason
 * @property string|null $notes
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read Collection<int, DistributionRunItem> $items
 */
class DistributionRun extends CompanyScopedModel
{
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'uuid',
        'client_uuid',
        'distribution_scheme_id',
        'distribution_scheme_version_id',
        'target_type',
        'vehicle_id',
        'vehicle_group_id',
        'accounting_period_id',
        'period_label',
        'result_date',
        'input_distributable_amount',
        'allocated_total_amount',
        'rounding_adjustment_amount',
        'status',
        'posting_status',
        'scheme_snapshot',
        'readiness',
        'beneficiary_totals',
        'calculated_at',
        'snapshot_locked_at',
        'snapshot_locked_by',
        'journal_entry_id',
        'posting_block_reason',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'target_type' => DistributionTargetType::class,
            'status' => DistributionRunStatus::class,
            'posting_status' => DistributionPostingStatus::class,
            'result_date' => 'date',
            'input_distributable_amount' => 'decimal:2',
            'allocated_total_amount' => 'decimal:2',
            'rounding_adjustment_amount' => 'decimal:2',
            'scheme_snapshot' => 'array',
            'readiness' => 'array',
            'beneficiary_totals' => 'array',
            'calculated_at' => 'datetime',
            'snapshot_locked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DistributionRun $run): void {
            if (empty($run->uuid)) {
                $run->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return BelongsTo<DistributionScheme, $this> */
    public function scheme(): BelongsTo
    {
        return $this->belongsTo(DistributionScheme::class, 'distribution_scheme_id');
    }

    /** @return BelongsTo<DistributionSchemeVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(DistributionSchemeVersion::class, 'distribution_scheme_version_id');
    }

    /** @return HasMany<DistributionRunItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(DistributionRunItem::class)->orderBy('stage_sort_order')->orderBy('member_sort_order');
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return BelongsTo<VehicleGroup, $this> */
    public function vehicleGroup(): BelongsTo
    {
        return $this->belongsTo(VehicleGroup::class);
    }

    /** @return BelongsTo<User, $this> */
    public function snapshotLockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'snapshot_locked_by');
    }
}
