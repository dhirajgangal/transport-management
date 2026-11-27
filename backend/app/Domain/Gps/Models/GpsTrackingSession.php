<?php

namespace App\Domain\Gps\Models;

use App\Domain\Gps\Enums\GpsSessionStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property int $driver_id
 * @property int $vehicle_id
 * @property int|null $trip_id
 * @property int|null $sync_device_id
 * @property int|null $consent_id
 * @property string $source
 * @property GpsSessionStatus $status
 * @property string $work_context
 * @property Carbon $started_at
 * @property Carbon|null $paused_at
 * @property Carbon|null $stopped_at
 */
class GpsTrackingSession extends CompanyScopedModel
{
    protected $table = 'gps_tracking_sessions';

    protected $fillable = [
        'uuid', 'company_id', 'user_id', 'driver_id', 'vehicle_id', 'trip_id', 'sync_device_id',
        'consent_id', 'source', 'status', 'work_context', 'started_at', 'paused_at', 'stopped_at',
        'stop_reason', 'meta',
    ];

    protected function casts(): array
    {
        return [
            'status' => GpsSessionStatus::class,
            'started_at' => 'datetime',
            'paused_at' => 'datetime',
            'stopped_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (GpsTrackingSession $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return BelongsTo<GpsTrackingConsent, $this> */
    public function consent(): BelongsTo
    {
        return $this->belongsTo(GpsTrackingConsent::class, 'consent_id');
    }
}
