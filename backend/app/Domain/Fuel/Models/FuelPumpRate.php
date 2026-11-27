<?php

namespace App\Domain\Fuel\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $company_id
 * @property int $fuel_pump_id
 * @property string $rate_per_litre
 * @property Carbon $effective_at
 * @property int|null $created_by
 */
class FuelPumpRate extends CompanyScopedModel
{
    protected $fillable = [
        'company_id',
        'fuel_pump_id',
        'rate_per_litre',
        'effective_at',
        'created_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'rate_per_litre' => 'decimal:2',
            'effective_at' => 'datetime',
        ];
    }

    public function fuelPump(): BelongsTo
    {
        return $this->belongsTo(FuelPump::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
