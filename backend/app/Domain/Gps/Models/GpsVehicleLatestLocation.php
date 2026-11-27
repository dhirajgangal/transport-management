<?php

namespace App\Domain\Gps\Models;

use App\Domain\Gps\Enums\GpsTrackingStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property int $vehicle_id
 * @property string $latitude
 * @property string $longitude
 * @property Carbon $recorded_at
 * @property Carbon $received_at
 * @property GpsTrackingStatus $tracking_status
 */
class GpsVehicleLatestLocation extends CompanyScopedModel
{
    protected $table = 'gps_vehicle_latest_locations';

    protected $fillable = [
        'company_id', 'vehicle_id', 'session_id', 'point_id', 'trip_id',
        'latitude', 'longitude', 'horizontal_accuracy_m', 'speed_mps', 'heading_deg', 'altitude_m',
        'recorded_at', 'received_at', 'source', 'tracking_status',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'horizontal_accuracy_m' => 'decimal:2',
            'speed_mps' => 'decimal:3',
            'heading_deg' => 'decimal:2',
            'altitude_m' => 'decimal:2',
            'recorded_at' => 'datetime',
            'received_at' => 'datetime',
            'tracking_status' => GpsTrackingStatus::class,
        ];
    }
}
