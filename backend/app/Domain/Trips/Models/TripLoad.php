<?php

namespace App\Domain\Trips\Models;

use App\Domain\Fleet\Models\Location;
use App\Domain\Fleet\Models\Material;
use App\Domain\Parties\Models\Party;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Domain\Trips\Enums\FreightBasis;
use App\Domain\Trips\Enums\LoadPaymentStatus;
use App\Models\User;
use Database\Factories\TripLoadFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property int $trip_id
 * @property int $sequence
 * @property string $freight_amount
 * @property FreightBasis $freight_basis
 */
class TripLoad extends CompanyScopedModel
{
    /** @use HasFactory<TripLoadFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'uuid',
        'trip_id',
        'sequence',
        'origin_location_id',
        'destination_location_id',
        'origin_name_snapshot',
        'destination_name_snapshot',
        'party_id',
        'material_id',
        'party_name_snapshot',
        'material_name_snapshot',
        'quantity',
        'estimated_weight',
        'estimated_weight_unit',
        'unit',
        'freight_basis',
        'rate',
        'distance_km',
        'freight_amount',
        'freight_amount_is_set',
        'payment_status',
        'payment_method',
        'loading_details',
        'unloading_details',
        'loading_date',
        'unloading_date',
        'is_legacy_single_load',
        'is_empty_travel',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'estimated_weight' => 'decimal:3',
            'rate' => 'decimal:4',
            'distance_km' => 'decimal:1',
            'freight_amount' => 'decimal:2',
            'freight_amount_is_set' => 'boolean',
            'freight_basis' => FreightBasis::class,
            'payment_status' => LoadPaymentStatus::class,
            'loading_date' => 'date',
            'unloading_date' => 'date',
            'is_legacy_single_load' => 'boolean',
            'is_empty_travel' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (TripLoad $load): void {
            if (empty($load->uuid)) {
                $load->uuid = (string) Str::uuid();
            }
        });
    }

    protected static function newFactory(): TripLoadFactory
    {
        return TripLoadFactory::new();
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function originLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'origin_location_id');
    }

    public function destinationLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'destination_location_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withTrashed();
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function stops(): HasMany
    {
        return $this->hasMany(TripStop::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
