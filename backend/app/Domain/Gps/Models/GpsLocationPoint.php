<?php

namespace App\Domain\Gps\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property string $client_location_uuid
 * @property int $session_id
 * @property int $vehicle_id
 * @property string $latitude
 * @property string $longitude
 * @property Carbon $recorded_at
 * @property Carbon $received_at
 * @property string $payload_hash
 * @property string $ingest_status
 */
class GpsLocationPoint extends CompanyScopedModel
{
    protected $table = 'gps_location_points';

    protected $fillable = [
        'company_id', 'client_location_uuid', 'session_id', 'vehicle_id', 'driver_id', 'trip_id',
        'latitude', 'longitude', 'horizontal_accuracy_m', 'speed_mps', 'heading_deg', 'altitude_m',
        'recorded_at', 'received_at', 'source', 'payload_hash', 'ingest_status', 'reject_code',
        'is_latest_candidate', 'meta',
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
            'is_latest_candidate' => 'boolean',
            'meta' => 'array',
        ];
    }
}
