<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Fleet\Enums\DriverCompensationType;
use App\Domain\Fleet\Enums\DriverEmploymentStatus;
use App\Domain\Fleet\Enums\SalaryType;
use App\Domain\Fleet\Support\RegistrationNumberNormalizer;
use App\Domain\Shared\Models\Attachment;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Models\User;
use Database\Factories\DriverFactory;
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
 * @property int|null $user_id
 * @property string $name
 * @property string $mobile
 * @property string|null $licence_number
 * @property SalaryType|null $salary_type
 * @property string|null $salary_amount
 * @property DriverCompensationType|null $compensation_type
 * @property DriverEmploymentStatus $employment_status
 * @property Carbon|null $licence_issued_on
 * @property Carbon|null $licence_expires_on
 * @property Carbon|null $joined_on
 * @property-read DriverVehicleAssignment|null $currentAssignment
 */
class Driver extends CompanyScopedModel
{
    /** @use HasFactory<DriverFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'uuid',
        'user_id',
        'membership_id',
        'name',
        'mobile',
        'address',
        'licence_number',
        'licence_number_normalized',
        'licence_type',
        'licence_issued_on',
        'licence_expires_on',
        'joined_on',
        'salary_type',
        'salary_amount',
        'compensation_type',
        'emergency_contact_name',
        'emergency_contact_mobile',
        'photo_attachment_id',
        'employment_status',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'salary_type' => SalaryType::class,
            'compensation_type' => DriverCompensationType::class,
            'employment_status' => DriverEmploymentStatus::class,
            'salary_amount' => 'decimal:2',
            'licence_issued_on' => 'date',
            'licence_expires_on' => 'date',
            'joined_on' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Driver $driver): void {
            if (empty($driver->uuid)) {
                $driver->uuid = (string) Str::uuid();
            }

            if (filled($driver->licence_number)) {
                $driver->licence_number_normalized = RegistrationNumberNormalizer::normalize(
                    (string) $driver->licence_number,
                );
            }
        });

        static::updating(function (Driver $driver): void {
            if ($driver->isDirty('licence_number')) {
                $driver->licence_number_normalized = filled($driver->licence_number)
                    ? RegistrationNumberNormalizer::normalize((string) $driver->licence_number)
                    : null;
            }
        });
    }

    protected static function newFactory(): DriverFactory
    {
        return DriverFactory::new();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<CompanyMembership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(CompanyMembership::class, 'membership_id');
    }

    public function photo(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'photo_attachment_id');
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
        return $this->hasMany(DriverDocument::class);
    }
}
