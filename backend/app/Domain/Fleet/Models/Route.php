<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use Database\Factories\RouteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property int $origin_location_id
 * @property int $destination_location_id
 * @property string|null $estimated_distance_km
 * @property MasterStatus $status
 * @property-read Location|null $origin
 * @property-read Location|null $destination
 */
class Route extends CompanyScopedModel
{
    /** @use HasFactory<RouteFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'name',
        'origin_location_id',
        'destination_location_id',
        'estimated_distance_km',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'estimated_distance_km' => 'decimal:2',
            'status' => MasterStatus::class,
        ];
    }

    protected static function newFactory(): RouteFactory
    {
        return RouteFactory::new();
    }

    public function origin(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'origin_location_id');
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'destination_location_id');
    }
}
