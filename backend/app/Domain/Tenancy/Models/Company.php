<?php

namespace App\Domain\Tenancy\Models;

use App\Domain\Tenancy\Enums\CompanyStatus;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property CompanyStatus $status
 * @property bool $subscription_enforcement
 * @property Carbon|null $subscription_onboarded_at
 * @property string|null $logo_path
 * @property Carbon|null $suspended_at
 * @property string|null $suspended_reason
 * @property int|null $suspended_by
 */
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'uuid',
        'name',
        'legal_name',
        'code',
        'status',
        'subscription_enforcement',
        'subscription_onboarded_at',
        'timezone',
        'locale',
        'currency',
        'contact_name',
        'contact_mobile',
        'contact_email',
        'city',
        'address',
        'logo_path',
        'suspended_at',
        'suspended_reason',
        'suspended_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => CompanyStatus::class,
            'subscription_enforcement' => 'boolean',
            'subscription_onboarded_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Company $company): void {
            if (empty($company->uuid)) {
                $company->uuid = (string) Str::uuid();
            }
        });
    }

    protected static function newFactory(): CompanyFactory
    {
        return CompanyFactory::new();
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(CompanyMembership::class);
    }

    public function settings(): HasMany
    {
        return $this->hasMany(CompanySetting::class);
    }

    public function branches(): HasMany
    {
        return $this->hasMany(CompanyBranch::class);
    }

    public function allowsAccess(): bool
    {
        return $this->status->allowsAccess();
    }

    public function hasLogo(): bool
    {
        return filled($this->logo_path);
    }
}
