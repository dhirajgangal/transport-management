<?php

namespace App\Domain\Shared\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property string $key
 * @property string $request_hash
 * @property int|null $response_code
 * @property array<string, mixed>|null $response_body
 * @property Carbon|null $expires_at
 * @property Carbon|null $locked_at
 */
class IdempotencyKey extends CompanyScopedModel
{
    protected $fillable = [
        'company_id',
        'user_id',
        'key',
        'method',
        'path',
        'request_hash',
        'response_code',
        'response_body',
        'locked_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'response_body' => 'array',
            'locked_at' => 'datetime',
            'expires_at' => 'datetime',
            'response_code' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
