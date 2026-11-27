<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\DistributionVersionStatus;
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
 * @property int $distribution_scheme_id
 * @property int $version_number
 * @property DistributionVersionStatus $status
 * @property Carbon|null $effective_from
 * @property Carbon|null $effective_to
 * @property Carbon|null $activated_at
 * @property int|null $activated_by
 * @property Carbon|null $superseded_at
 * @property string|null $notes
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read DistributionScheme|null $scheme
 * @property-read Collection<int, DistributionStage> $stages
 */
class DistributionSchemeVersion extends CompanyScopedModel
{
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'uuid',
        'distribution_scheme_id',
        'version_number',
        'status',
        'effective_from',
        'effective_to',
        'activated_at',
        'activated_by',
        'superseded_at',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => DistributionVersionStatus::class,
            'effective_from' => 'date',
            'effective_to' => 'date',
            'activated_at' => 'datetime',
            'superseded_at' => 'datetime',
            'version_number' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DistributionSchemeVersion $version): void {
            if (empty($version->uuid)) {
                $version->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return BelongsTo<DistributionScheme, $this> */
    public function scheme(): BelongsTo
    {
        return $this->belongsTo(DistributionScheme::class, 'distribution_scheme_id');
    }

    /** @return HasMany<DistributionStage, $this> */
    public function stages(): HasMany
    {
        return $this->hasMany(DistributionStage::class)->orderBy('sort_order');
    }

    /** @return BelongsTo<User, $this> */
    public function activatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }
}
