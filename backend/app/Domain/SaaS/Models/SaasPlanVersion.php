<?php

namespace App\Domain\SaaS\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $saas_plan_id
 * @property int $version_number
 * @property string $currency
 * @property string|null $price_monthly
 * @property string|null $price_yearly
 * @property bool $trial_enabled
 * @property int|null $trial_days
 * @property int|null $limit_vehicles
 * @property int|null $limit_drivers
 * @property int|null $limit_users
 * @property int|null $limit_storage_bytes
 * @property list<string>|null $feature_codes
 * @property array<string, mixed>|null $entitlement_snapshot
 * @property Carbon $effective_from
 * @property Carbon|null $effective_to
 * @property bool $is_current
 */
class SaasPlanVersion extends Model
{
    protected $table = 'saas_plan_versions';

    protected $fillable = [
        'uuid', 'saas_plan_id', 'version_number', 'currency', 'price_monthly', 'price_yearly',
        'trial_enabled', 'trial_days', 'limit_vehicles', 'limit_drivers', 'limit_users',
        'limit_storage_bytes', 'feature_codes', 'entitlement_snapshot', 'effective_from',
        'effective_to', 'is_current', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'trial_enabled' => 'boolean',
            'is_current' => 'boolean',
            'feature_codes' => 'array',
            'entitlement_snapshot' => 'array',
            'effective_from' => 'datetime',
            'effective_to' => 'datetime',
            'price_monthly' => 'decimal:2',
            'price_yearly' => 'decimal:2',
            'trial_days' => 'integer',
            'limit_vehicles' => 'integer',
            'limit_drivers' => 'integer',
            'limit_users' => 'integer',
            'limit_storage_bytes' => 'integer',
            'version_number' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (SaasPlanVersion $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return BelongsTo<SaasPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SaasPlan::class, 'saas_plan_id');
    }

    /**
     * @return array{vehicles: int|null, drivers: int|null, users: int|null, storage_bytes: int|null}
     */
    public function limitsArray(): array
    {
        return [
            'vehicles' => $this->limit_vehicles,
            'drivers' => $this->limit_drivers,
            'users' => $this->limit_users,
            'storage_bytes' => $this->limit_storage_bytes,
        ];
    }
}
