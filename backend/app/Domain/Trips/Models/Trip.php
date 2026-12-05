<?php

namespace App\Domain\Trips\Models;

use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\Location;
use App\Domain\Fleet\Models\Material;
use App\Domain\Fleet\Models\Route;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Parties\Models\Party;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Domain\Tenancy\Models\CompanyBranch;
use App\Domain\Trips\Enums\TripStatus;
use App\Models\User;
use Database\Factories\TripFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property string $uuid
 * @property string $trip_number
 * @property TripStatus $status
 * @property int|null $vehicle_id
 * @property int|null $driver_id
 * @property int|null $party_id
 * @property string $freight_amount
 * @property bool $legacy_freight_mode
 * @property string|null $contribution_amount
 * @property Carbon|null $accounting_date
 * @property string|null $client_uuid
 * @property string|null $odometer_start
 * @property string|null $odometer_end
 * @property string|null $actual_distance
 * @property string|null $material_quantity
 * @property string|null $material_unit
 * @property string|null $payment_method
 * @property string|null $loading_details
 * @property string|null $unloading_details
 * @property Carbon|null $planned_start_date
 * @property-read Collection<int, DieselEntry> $dieselEntries
 * @property-read Collection<int, TripExpense> $expenses
 * @property-read Collection<int, TripAdvance> $advances
 * @property-read Collection<int, TripLoad> $loads
 * @property-read Collection<int, TripStop> $stops
 * @property-read Collection<int, TripStatusHistory> $statusHistories
 */
class Trip extends CompanyScopedModel
{
    /** @use HasFactory<TripFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'uuid',
        'client_uuid',
        'trip_number',
        'status',
        'branch_id',
        'vehicle_id',
        'driver_id',
        'party_id',
        'route_id',
        'material_id',
        'origin_location_id',
        'destination_location_id',
        'vehicle_registration_snapshot',
        'driver_name_snapshot',
        'party_name_snapshot',
        'route_name_snapshot',
        'material_name_snapshot',
        'material_quantity',
        'material_unit',
        'origin_name_snapshot',
        'destination_name_snapshot',
        'planned_start_date',
        'planned_end_date',
        'assigned_at',
        'started_at',
        'completed_at',
        'verified_at',
        'verified_by',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'odometer_start',
        'odometer_end',
        'actual_distance',
        'freight_amount',
        'legacy_freight_mode',
        'contribution_amount',
        'accounting_date',
        'payment_method',
        'loading_details',
        'unloading_details',
        'notes',
        'last_correction_reason',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => TripStatus::class,
            'planned_start_date' => 'date',
            'planned_end_date' => 'date',
            'accounting_date' => 'date',
            'assigned_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'verified_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'odometer_start' => 'decimal:1',
            'odometer_end' => 'decimal:1',
            'actual_distance' => 'decimal:1',
            'material_quantity' => 'decimal:3',
            'freight_amount' => 'decimal:2',
            'contribution_amount' => 'decimal:2',
            'legacy_freight_mode' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Trip $trip): void {
            if (empty($trip->uuid)) {
                $trip->uuid = (string) Str::uuid();
            }
        });
    }

    protected static function newFactory(): TripFactory
    {
        return TripFactory::new();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(CompanyBranch::class, 'branch_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withTrashed();
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function originLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'origin_location_id');
    }

    public function destinationLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'destination_location_id');
    }

    public function dieselEntries(): HasMany
    {
        return $this->hasMany(DieselEntry::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(TripExpense::class);
    }

    public function advances(): HasMany
    {
        return $this->hasMany(TripAdvance::class);
    }

    public function loads(): HasMany
    {
        return $this->hasMany(TripLoad::class)->orderBy('sequence');
    }

    /**
     * Places only: what a trip heading needs, with no freight or party fields.
     *
     * @return HasMany<TripLoad, $this>
     */
    public function routeLoads(): HasMany
    {
        return $this->loads()->select(['id', 'company_id', 'trip_id', 'sequence', 'origin_name_snapshot', 'destination_name_snapshot']);
    }

    public function stops(): HasMany
    {
        return $this->hasMany(TripStop::class)->orderBy('sequence');
    }

    public function advanceSettlement(): HasOne
    {
        return $this->hasOne(DriverAdvanceSettlement::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(TripStatusHistory::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
