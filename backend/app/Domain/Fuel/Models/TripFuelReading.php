<?php

namespace App\Domain\Fuel\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Support\Str;

class TripFuelReading extends CompanyScopedModel
{
    protected $table = 'trip_fuel_readings';

    protected $fillable = [
        'uuid', 'company_id', 'trip_id', 'vehicle_id',
        'opening_tank_litres', 'opening_tank_known', 'opening_recorded_at', 'opening_photo_attachment_id',
        'closing_tank_litres', 'closing_tank_known', 'closing_recorded_at', 'closing_photo_attachment_id',
        'requested_method', 'opening_full_tank_diesel_entry_id', 'closing_full_tank_diesel_entry_id',
        'client_uuid', 'meta', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'opening_tank_litres' => 'decimal:3',
            'closing_tank_litres' => 'decimal:3',
            'opening_tank_known' => 'boolean',
            'closing_tank_known' => 'boolean',
            'opening_recorded_at' => 'datetime',
            'closing_recorded_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (TripFuelReading $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }
}
