<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Fleet\Enums\VehicleOwnershipType;
use App\Domain\Fleet\Support\RegistrationNumberNormalizer;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Shared\Models\Attachment;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Domain\Tenancy\Models\CompanyBranch;
use App\Models\User;
use Database\Factories\VehicleFactory;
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
 * @property string $registration_number
 * @property VehicleOwnershipType $ownership_type
 * @property MasterStatus $status
 * @property string $opening_odometer
 * @property string $current_odometer
 * @property Carbon|null $insurance_expires_on
 * @property Carbon|null $fitness_expires_on
 * @property Carbon|null $permit_expires_on
 * @property Carbon|null $puc_expires_on
 * @property-read VehicleType|null $vehicleType
 * @property-read DriverVehicleAssignment|null $currentAssignment
 * @property-read Collection<int, VehicleDocument> $documents
 */
class Vehicle extends CompanyScopedModel
{
    /** @use HasFactory<VehicleFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'uuid',
        'branch_id',
        'vehicle_type_id',
        'registration_number',
        'registration_number_normalized',
        'brand',
        'model',
        'manufacturing_year',
        'ownership_type',
        'loading_capacity',
        'capacity_unit',
        'fuel_type',
        'opening_odometer',
        'current_odometer',
        'rented_owner_name',
        'rented_owner_mobile',
        'rented_owner_address',
        'image_attachment_id',
        'insurance_policy_number',
        'insurance_provider',
        'insurance_expires_on',
        'fitness_certificate_number',
        'fitness_expires_on',
        'permit_number',
        'permit_expires_on',
        'puc_number',
        'puc_expires_on',
        'notes',
        'status',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'ownership_type' => VehicleOwnershipType::class,
            'status' => MasterStatus::class,
            'loading_capacity' => 'decimal:3',
            'opening_odometer' => 'decimal:1',
            'current_odometer' => 'decimal:1',
            'insurance_expires_on' => 'date',
            'fitness_expires_on' => 'date',
            'permit_expires_on' => 'date',
            'puc_expires_on' => 'date',
            'manufacturing_year' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Vehicle $vehicle): void {
            if (empty($vehicle->uuid)) {
                $vehicle->uuid = (string) Str::uuid();
            }

            $vehicle->registration_number_normalized = RegistrationNumberNormalizer::normalize(
                (string) $vehicle->registration_number,
            );
        });

        static::updating(function (Vehicle $vehicle): void {
            if ($vehicle->isDirty('registration_number')) {
                $vehicle->registration_number_normalized = RegistrationNumberNormalizer::normalize(
                    (string) $vehicle->registration_number,
                );
            }
        });
    }

    protected static function newFactory(): VehicleFactory
    {
        return VehicleFactory::new();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(CompanyBranch::class, 'branch_id');
    }

    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class);
    }

    public function image(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'image_attachment_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(DriverVehicleAssignment::class);
    }

    public function currentAssignment(): HasOne
    {
        return $this->hasOne(DriverVehicleAssignment::class)
            ->whereNull('assigned_to')
            ->latestOfMany('assigned_from');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(VehicleDocument::class);
    }

    public function partners(): HasMany
    {
        return $this->hasMany(VehiclePartner::class);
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
