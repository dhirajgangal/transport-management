<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\DistributionSchemeStatus;
use App\Domain\Accounting\Enums\DistributionTargetType;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehicleGroup;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property string $uuid
 * @property string $name
 * @property string|null $description
 * @property DistributionTargetType $target_type
 * @property int|null $vehicle_id
 * @property int|null $vehicle_group_id
 * @property DistributionSchemeStatus $status
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read Collection<int, DistributionSchemeVersion> $versions
 */
class DistributionScheme extends CompanyScopedModel
{
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'uuid',
        'name',
        'description',
        'target_type',
        'vehicle_id',
        'vehicle_group_id',
        'status',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'target_type' => DistributionTargetType::class,
            'status' => DistributionSchemeStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DistributionScheme $scheme): void {
            if (empty($scheme->uuid)) {
                $scheme->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return HasMany<DistributionSchemeVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(DistributionSchemeVersion::class);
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
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
