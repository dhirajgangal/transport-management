<?php

namespace App\Domain\SaaS\Models;

use App\Domain\SaaS\Enums\BillingInterval;
use App\Domain\SaaS\Enums\SubscriptionStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property int $saas_plan_id
 * @property int $saas_plan_version_id
 * @property SubscriptionStatus $status
 * @property BillingInterval|null $billing_interval
 * @property string $currency
 * @property string|null $price_snapshot
 * @property array<string, mixed>|null $entitlement_snapshot
 * @property array<string, mixed>|null $limits_snapshot
 * @property Carbon|null $trial_started_at
 * @property Carbon|null $trial_ends_at
 * @property Carbon|null $current_period_end
 * @property bool $trial_consumed
 */
class SaasSubscription extends CompanyScopedModel
{
    protected $table = 'saas_subscriptions';

    protected $fillable = [
        'uuid', 'company_id', 'saas_plan_id', 'saas_plan_version_id', 'status', 'billing_interval',
        'currency', 'price_snapshot', 'entitlement_snapshot', 'limits_snapshot',
        'trial_started_at', 'trial_ends_at', 'started_at', 'current_period_start', 'current_period_end',
        'cancelled_at', 'suspended_at', 'expired_at', 'trial_consumed', 'cancel_reason', 'meta',
        'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'billing_interval' => BillingInterval::class,
            'price_snapshot' => 'decimal:2',
            'entitlement_snapshot' => 'array',
            'limits_snapshot' => 'array',
            'trial_started_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'started_at' => 'datetime',
            'current_period_start' => 'datetime',
            'current_period_end' => 'datetime',
            'cancelled_at' => 'datetime',
            'suspended_at' => 'datetime',
            'expired_at' => 'datetime',
            'trial_consumed' => 'boolean',
            'meta' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (SaasSubscription $row): void {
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

    /** @return BelongsTo<SaasPlanVersion, $this> */
    public function planVersion(): BelongsTo
    {
        return $this->belongsTo(SaasPlanVersion::class, 'saas_plan_version_id');
    }

    /** @return HasMany<SaasSubscriptionEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(SaasSubscriptionEvent::class, 'saas_subscription_id');
    }
}
