<?php

namespace App\Domain\Sync\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $conflict_code
 * @property string $status
 * @property array<int, string>|null $supported_resolutions
 * @property array<string, mixed>|null $safe_details
 */
class SyncConflict extends CompanyScopedModel
{
    protected $fillable = [
        'company_id', 'user_id', 'sync_operation_id', 'operation_uuid', 'conflict_code',
        'entity_type', 'entity_id', 'safe_details', 'supported_resolutions', 'status',
        'resolution_action', 'resolved_at', 'resolved_by',
    ];

    protected function casts(): array
    {
        return [
            'safe_details' => 'array',
            'supported_resolutions' => 'array',
            'resolved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<SyncOperation, $this> */
    public function operation(): BelongsTo
    {
        return $this->belongsTo(SyncOperation::class, 'sync_operation_id');
    }
}
