<?php

namespace App\Domain\Fuel\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Support\Str;

class TripMileageSnapshot extends CompanyScopedModel
{
    protected $table = 'trip_mileage_snapshots';

    protected $fillable = [
        'uuid', 'company_id', 'trip_id', 'vehicle_id', 'calculation_version',
        'measurement_method', 'calculation_status', 'is_estimated',
        'odometer_start_km', 'odometer_end_km', 'distance_km', 'gps_observed_distance_km',
        'fuel_purchased_litres', 'fuel_purchased_amount', 'fuel_consumed_litres',
        'fuel_consumed_known', 'km_per_litre', 'purchased_cost_per_km',
        'expected_km_per_litre', 'low_mileage_warning', 'data_completeness', 'source_refs',
        'result', 'creates_expense_journal', 'calculated_by', 'calculated_at',
    ];

    protected function casts(): array
    {
        return [
            'is_estimated' => 'boolean',
            'fuel_consumed_known' => 'boolean',
            'low_mileage_warning' => 'boolean',
            'creates_expense_journal' => 'boolean',
            'data_completeness' => 'array',
            'source_refs' => 'array',
            'result' => 'array',
            'calculated_at' => 'datetime',
            'odometer_start_km' => 'decimal:1',
            'odometer_end_km' => 'decimal:1',
            'distance_km' => 'decimal:1',
            'gps_observed_distance_km' => 'decimal:3',
            'fuel_purchased_litres' => 'decimal:3',
            'fuel_purchased_amount' => 'decimal:2',
            'fuel_consumed_litres' => 'decimal:3',
            'km_per_litre' => 'decimal:3',
            'purchased_cost_per_km' => 'decimal:4',
            'expected_km_per_litre' => 'decimal:3',
            'calculation_version' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (TripMileageSnapshot $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }
}
