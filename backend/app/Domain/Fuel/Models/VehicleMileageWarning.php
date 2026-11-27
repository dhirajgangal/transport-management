<?php

namespace App\Domain\Fuel\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Support\Str;

class VehicleMileageWarning extends CompanyScopedModel
{
    protected $table = 'vehicle_mileage_warnings';

    protected $fillable = [
        'uuid', 'company_id', 'vehicle_id', 'trip_id', 'trip_mileage_snapshot_id',
        'warning_type', 'observed_km_per_litre', 'threshold_km_per_litre',
        'status', 'from_verified_measurement', 'evidence', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'observed_km_per_litre' => 'decimal:3',
            'threshold_km_per_litre' => 'decimal:3',
            'from_verified_measurement' => 'boolean',
            'evidence' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (VehicleMileageWarning $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }
}
