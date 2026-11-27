<?php

namespace App\Domain\Fuel\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Support\Str;

class VehicleMileageSetting extends CompanyScopedModel
{
    protected $table = 'vehicle_mileage_settings';

    protected $fillable = [
        'uuid', 'company_id', 'vehicle_id', 'preferred_method',
        'expected_km_per_litre', 'low_mileage_threshold_km_per_litre', 'tank_capacity_litres',
        'warnings_enabled', 'effective_from', 'effective_to', 'meta',
        'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'expected_km_per_litre' => 'decimal:3',
            'low_mileage_threshold_km_per_litre' => 'decimal:3',
            'tank_capacity_litres' => 'decimal:3',
            'warnings_enabled' => 'boolean',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'meta' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (VehicleMileageSetting $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }
}
