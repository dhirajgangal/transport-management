<?php

namespace App\Domain\Sync\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property string $uuid
 * @property string $device_uuid
 * @property string $status
 * @property string|null $protocol_version
 * @property int|null $last_pull_cursor
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $revoked_at
 */
class SyncDevice extends CompanyScopedModel
{
    protected $fillable = [
        'company_id', 'user_id', 'uuid', 'device_uuid', 'device_name', 'platform',
        'app_version', 'protocol_version', 'personal_access_token_id', 'status',
        'last_seen_at', 'revoked_at', 'revoked_by', 'revoke_reason', 'last_pull_cursor', 'meta',
    ];

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
            'revoked_at' => 'datetime',
            'meta' => 'array',
            'last_pull_cursor' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (SyncDevice $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && $this->revoked_at === null;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
