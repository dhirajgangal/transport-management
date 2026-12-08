<?php

namespace App\Models;

use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\PlatformRole;
use App\Domain\Tenancy\Models\CompanyMembership;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property string|null $email
 * @property string|null $mobile
 * @property string|null $pin_hash
 * @property string|null $pin_key_id
 * @property Carbon|null $pin_set_at
 * @property Carbon|null $email_verified_at
 * @property string $status
 * @property bool $is_platform_admin
 * @property PlatformRole|null $platform_role
 * @property string|null $mfa_secret
 * @property string|null $mfa_pending_secret
 * @property Carbon|null $mfa_confirmed_at
 * @property Carbon|null $mfa_passed_at
 * @property Carbon|null $last_login_at
 */
#[Fillable([
    'name',
    'email',
    'mobile',
    'password',
    'locale',
    'preferred_theme',
    'status',
    'is_platform_admin',
    'platform_role',
    'mfa_secret',
    'mfa_confirmed_at',
    'mfa_passed_at',
    'last_login_at',
])]
#[Hidden(['password', 'remember_token', 'mfa_secret', 'mfa_pending_secret', 'pin_hash', 'pin_key_id'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /** A model built in memory still answers for the PIN columns. */
    protected $attributes = ['pin_hash' => null, 'pin_key_id' => null, 'pin_set_at' => null, 'email_verified_at' => null];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_platform_admin' => 'boolean',
            'platform_role' => PlatformRole::class,
            'mfa_confirmed_at' => 'datetime',
            'mfa_passed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'mfa_secret' => 'encrypted',
            'mfa_pending_secret' => 'encrypted',
        ];
    }

    /** @return HasMany<CompanyMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(CompanyMembership::class);
    }

    /** @return HasMany<CompanyMembership, $this> */
    public function activeMemberships(): HasMany
    {
        return $this->memberships()->where('status', MembershipStatus::Active->value);
    }

    public function isPlatformAdmin(): bool
    {
        return $this->is_platform_admin === true;
    }

    public function hasMfaEnabled(): bool
    {
        return $this->mfa_confirmed_at !== null && filled($this->mfa_secret);
    }

    public function scopeFindByLoginIdentifier(Builder $query, string $identifier): Builder
    {
        $identifier = trim($identifier);

        return $query->where(function (Builder $inner) use ($identifier): void {
            $inner->where('email', $identifier)
                ->orWhere('mobile', $identifier);
        });
    }
}
