<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Fleet\Enums\PartnerType;
use App\Domain\Shared\Enums\MasterStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Models\User;
use Database\Factories\PartnerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property int|null $membership_id
 * @property string $uuid
 * @property string $name
 * @property string|null $mobile
 * @property Carbon|null $joined_on
 * @property MasterStatus $status
 */
class Partner extends CompanyScopedModel
{
    /** @use HasFactory<PartnerFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'uuid',
        'name',
        'partner_type',
        'mobile',
        'email',
        'address',
        'joined_on',
        'notes',
        'status',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'joined_on' => 'date',
            'status' => MasterStatus::class,
            'partner_type' => PartnerType::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Partner $partner): void {
            if (empty($partner->uuid)) {
                $partner->uuid = (string) Str::uuid();
            }
        });
    }

    protected static function newFactory(): PartnerFactory
    {
        return PartnerFactory::new();
    }

    public function vehiclePartners(): HasMany
    {
        return $this->hasMany(VehiclePartner::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
