<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property int $vehicle_id
 * @property int $driver_id
 * @property Carbon $assigned_from
 * @property Carbon|null $assigned_to
 * @property bool $is_primary
 * @property string|null $notes
 * @property-read Driver|null $driver
 * @property-read Vehicle|null $vehicle
 */
class DriverVehicleAssignment extends CompanyScopedModel
{
    protected $fillable = [
        'company_id',
        'vehicle_id',
        'driver_id',
        'assigned_from',
        'assigned_to',
        'is_primary',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'assigned_from' => 'datetime',
            'assigned_to' => 'datetime',
            'is_primary' => 'boolean',
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isOpen(): bool
    {
        return $this->assigned_to === null;
    }
}
