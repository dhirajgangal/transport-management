<?php

namespace App\Domain\Trips\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use App\Domain\Trips\Enums\TripStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $company_id
 * @property int $trip_id
 * @property TripStatus|null $from_status
 * @property TripStatus $to_status
 */
class TripStatusHistory extends CompanyScopedModel
{
    public $timestamps = false;

    protected $fillable = [
        'company_id',
        'trip_id',
        'from_status',
        'to_status',
        'reason',
        'changed_by',
        'meta',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'from_status' => TripStatus::class,
            'to_status' => TripStatus::class,
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
