<?php

namespace App\Domain\SaaS\Models;

use App\Domain\SaaS\Enums\PlanStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property string $code
 * @property string $name
 * @property PlanStatus $status
 */
class SaasPlan extends Model
{
    protected $table = 'saas_plans';

    protected $fillable = [
        'uuid', 'code', 'name', 'description', 'status', 'sort_order', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => PlanStatus::class,
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (SaasPlan $plan): void {
            if (empty($plan->uuid)) {
                $plan->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return HasMany<SaasPlanVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(SaasPlanVersion::class, 'saas_plan_id');
    }

    /** @return HasOne<SaasPlanVersion, $this> */
    public function currentVersion(): HasOne
    {
        return $this->hasOne(SaasPlanVersion::class, 'saas_plan_id')->where('is_current', true);
    }
}
