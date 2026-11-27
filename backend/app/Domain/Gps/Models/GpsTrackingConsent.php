<?php

namespace App\Domain\Gps\Models;

use App\Domain\Gps\Enums\GpsConsentStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property string $policy_version
 * @property GpsConsentStatus $status
 * @property Carbon $granted_at
 * @property Carbon|null $withdrawn_at
 */
class GpsTrackingConsent extends CompanyScopedModel
{
    protected $table = 'gps_tracking_consents';

    protected $fillable = [
        'uuid', 'company_id', 'user_id', 'driver_id', 'sync_device_id', 'policy_version',
        'status', 'granted_at', 'withdrawn_at', 'withdrawal_reason', 'meta',
    ];

    protected function casts(): array
    {
        return [
            'status' => GpsConsentStatus::class,
            'granted_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (GpsTrackingConsent $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }

    public function isActive(): bool
    {
        return $this->status === GpsConsentStatus::Granted && $this->withdrawn_at === null;
    }
}
