<?php

namespace App\Domain\Tenancy\Models;

use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\RolePermissionRegistry;
use App\Models\User;
use Database\Factories\CompanyMembershipFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $company_id
 * @property int $user_id
 * @property TenantRole $role
 * @property MembershipStatus $status
 * @property Carbon|null $accepted_at
 * @property string|null $pin_hash
 * @property string|null $pin_key_id
 * @property int|null $pin_length
 * @property Carbon|null $login_disabled_at
 * @property Carbon|null $pin_migrated_at
 * @property-read Company|null $company
 * @property-read User|null $user
 */
class CompanyMembership extends Model
{
    /** @use HasFactory<CompanyMembershipFactory> */
    use HasFactory, SoftDeletes;

    /** Set only on the membership a temporary PIN has just opened. Never stored. */
    public ?\stdClass $temporaryCredential = null;

    protected $fillable = [
        'company_id',
        'user_id',
        'role',
        'status',
        'invited_by',
        'invited_at',
        'accepted_at',
    ];

    /** A model built in memory still answers for the sign-in columns. */
    protected $attributes = [
        'pin_hash' => null, 'pin_key_id' => null, 'pin_length' => null, 'login_disabled_at' => null, 'pin_migrated_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'role' => TenantRole::class,
            'status' => MembershipStatus::class,
            'invited_at' => 'datetime',
            'accepted_at' => 'datetime',
            'login_disabled_at' => 'datetime',
            'pin_migrated_at' => 'datetime',
            'pin_length' => 'integer',
        ];
    }

    protected static function newFactory(): CompanyMembershipFactory
    {
        return CompanyMembershipFactory::new();
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /**
     * Memberships the current kind of sign-in may open: never one whose app login is off, and a
     * password session not one that has already moved to a 6-digit PIN.
     *
     * @param  Builder<CompanyMembership>  $query
     */
    public function scopeOpenToSignIn(Builder $query, bool $passwordSession): void
    {
        $query->whereNull('login_disabled_at');
        if ($passwordSession) {
            config('auth_policy.legacy_password') ? $query->whereNull('pin_migrated_at') : $query->whereRaw('1 = 0');
        }
    }

    /** Where this person's app login stands in this company: off, an up-to-date PIN, or the old way. */
    public function loginState(): string
    {
        if ($this->login_disabled_at !== null || $this->status !== MembershipStatus::Active) {
            return 'disabled';
        }
        $current = $this->role === TenantRole::Owner
            ? $this->user?->pin_hash !== null
            : $this->pin_hash !== null && $this->pin_length === 6;

        return $current ? 'pin' : 'legacy';
    }

    public function isActive(): bool
    {
        return $this->status === MembershipStatus::Active;
    }

    /**
     * @return list<string>
     */
    public function permissions(): array
    {
        return RolePermissionRegistry::forRole($this->role);
    }

    public function can(string $permission): bool
    {
        return RolePermissionRegistry::roleCan($this->role, $permission);
    }
}
