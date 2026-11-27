<?php

namespace App\Domain\Trips\Models;

use App\Domain\Fleet\Models\Location;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Domain\Trips\Enums\TripStopType;
use App\Models\User;
use Database\Factories\TripStopFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class TripStop extends CompanyScopedModel
{
    /** @use HasFactory<TripStopFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'uuid',
        'trip_id',
        'trip_load_id',
        'sequence',
        'stop_type',
        'location_id',
        'location_name_snapshot',
        'address',
        'planned_at',
        'arrived_at',
        'departed_at',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'stop_type' => TripStopType::class,
            'planned_at' => 'datetime',
            'arrived_at' => 'datetime',
            'departed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (TripStop $stop): void {
            if (empty($stop->uuid)) {
                $stop->uuid = (string) Str::uuid();
            }
        });
    }

    protected static function newFactory(): TripStopFactory
    {
        return TripStopFactory::new();
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function tripLoad(): BelongsTo
    {
        return $this->belongsTo(TripLoad::class, 'trip_load_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
