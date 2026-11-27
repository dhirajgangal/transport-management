<?php

namespace App\Domain\Fastag\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property int $fastag_provider_id
 * @property string $uuid
 * @property string $display_name
 * @property string $status
 * @property string|null $credential_ciphertext
 * @property string|null $credential_fingerprint
 * @property array<string, mixed>|null $capabilities_snapshot
 * @property Carbon|null $verified_at
 * @property Carbon|null $revoked_at
 */
class FastagConnection extends CompanyScopedModel
{
    use SoftDeletes;

    protected $table = 'fastag_connections';

    protected $fillable = [
        'uuid', 'company_id', 'fastag_provider_id', 'display_name', 'status',
        'credential_ciphertext', 'credential_fingerprint', 'capabilities_snapshot',
        'verified_at', 'revoked_at', 'last_error_code', 'last_error_message',
        'sync_cursor', 'last_successful_sync_at', 'sync_locked_at', 'sync_lock_token',
        'meta', 'created_by', 'updated_by',
    ];

    protected $hidden = [
        'credential_ciphertext',
        'sync_lock_token',
    ];

    protected function casts(): array
    {
        return [
            'capabilities_snapshot' => 'array',
            'meta' => 'array',
            'verified_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_successful_sync_at' => 'datetime',
            'sync_locked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (FastagConnection $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return BelongsTo<FastagProvider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(FastagProvider::class, 'fastag_provider_id');
    }

    public function isVerified(): bool
    {
        return $this->status === 'verified' && $this->revoked_at === null;
    }
}
