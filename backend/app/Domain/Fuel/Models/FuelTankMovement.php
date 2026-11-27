<?php

namespace App\Domain\Fuel\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Support\Str;

class FuelTankMovement extends CompanyScopedModel
{
    protected $table = 'fuel_tank_movements';

    protected $fillable = [
        'uuid', 'company_id', 'vehicle_id', 'trip_id', 'movement_type',
        'litres', 'occurred_at', 'notes', 'client_uuid', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'litres' => 'decimal:3',
            'occurred_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (FuelTankMovement $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }
}
