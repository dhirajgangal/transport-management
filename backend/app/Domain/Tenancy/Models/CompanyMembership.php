<?php

namespace App\Domain\Tenancy\Models;

use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\RolePermissionRegistry;
use App\Models\User;
use Database\Factories\CompanyMembershipFactory;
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
 * @property-read Company|null $company
 * @property-read User|null $user
 */
class CompanyMembership extends Model
{
    /** @use HasFactory<CompanyMembershipFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'user_id',
        'role',
        'status',
        'invited_by',
        'invited_at',
        'accepted_at',
    ];

    protected function casts(): array
    {
        return [
            'role' => TenantRole::class,
            'status' => MembershipStatus::class,
            'invited_at' => 'datetime',
            'accepted_at' => 'datetime',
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
