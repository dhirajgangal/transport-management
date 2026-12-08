<?php

namespace App\Domain\Fuel\Models;

use App\Domain\Accounting\Models\Payable;
use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\DriverVehicleAssignment;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fuel\Enums\DieselPaymentMode;
use App\Domain\Shared\Models\Attachment;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Domain\Trips\Enums\AllocationScope;
use App\Domain\Trips\Models\Trip;
use App\Models\User;
use Database\Factories\DieselEntryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property string $uuid
 * @property int|null $trip_id
 * @property int $vehicle_id
 * @property int $fuel_pump_id
 * @property string $litres
 * @property string $rate_per_litre
 * @property string $amount
 * @property string|null $entry_basis
 * @property string $odometer_reading
 * @property bool $is_full_tank
 * @property bool $rate_overridden
 */
class DieselEntry extends CompanyScopedModel
{
    /** @use HasFactory<DieselEntryFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'uuid',
        'client_uuid',
        'trip_id',
        'trip_load_id',
        'allocation_scope',
        'vehicle_id',
        'driver_id',
        'fuel_pump_id',
        'filled_on',
        'filled_at',
        'litres',
        'rate_per_litre',
        'amount',
        'entry_basis',
        'rate_overridden',
        'rate_override_reason',
        'odometer_reading',
        'is_full_tank',
        'fuel_movement_kind',
        'payment_mode',
        'receipt_attachment_id',
        'notes',
        'verified_at',
        'verified_by',
        'last_correction_reason',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'filled_on' => 'date',
            'filled_at' => 'datetime',
            'litres' => 'decimal:3',
            'rate_per_litre' => 'decimal:2',
            'amount' => 'decimal:2',
            'rate_overridden' => 'boolean',
            'odometer_reading' => 'decimal:1',
            'is_full_tank' => 'boolean',
            'payment_mode' => DieselPaymentMode::class,
            'verified_at' => 'datetime',
            'allocation_scope' => AllocationScope::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DieselEntry $entry): void {
            if (empty($entry->uuid)) {
                $entry->uuid = (string) Str::uuid();
            }
        });
    }

    protected static function newFactory(): DieselEntryFactory
    {
        return DieselEntryFactory::new();
    }

    /** @return Builder<static> */
    public static function visibleToDriver(?int $driverId): Builder
    {
        $query = static::query();
        if ($driverId === null) {
            return $query->whereRaw('1 = 0');
        }

        $assignments = DriverVehicleAssignment::query()
            ->select('vehicle_id')
            ->where('driver_id', $driverId)
            ->whereColumn('assigned_from', '<=', 'diesel_entries.filled_at')
            ->where(fn (Builder $window) => $window->whereNull('assigned_to')
                ->orWhereColumn('assigned_to', '>', 'diesel_entries.filled_at'));

        return $query->where('driver_id', $driverId)
            ->whereIn('vehicle_id', $assignments)
            ->where(fn (Builder $rows) => $rows->whereNull('trip_id')
                ->orWhereHas('trip', fn (Builder $trip) => $trip->where('driver_id', $driverId)
                    ->whereColumn('trips.vehicle_id', 'diesel_entries.vehicle_id')));
    }

    /** The pump posting of this entry. While it exists the posted values cannot be edited. */
    public function payable(): HasOne
    {
        return $this->hasOne(Payable::class, 'diesel_entry_id');
    }

    /** @return BelongsTo<Trip, $this> */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function fuelPump(): BelongsTo
    {
        return $this->belongsTo(FuelPump::class)->withTrashed();
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'receipt_attachment_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
