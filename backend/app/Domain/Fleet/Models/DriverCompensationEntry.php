<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Fleet\Enums\DriverCompensationType;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Domain\Trips\Models\Trip;
use App\Models\User;
use Database\Factories\DriverCompensationEntryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property string $rate_snapshot
 * @property string $amount
 * @property string $paid_amount
 * @property string|null $posting_status
 * @property int|null $journal_entry_id
 */
class DriverCompensationEntry extends CompanyScopedModel
{
    /** @use HasFactory<DriverCompensationEntryFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'uuid',
        'client_uuid',
        'trip_id',
        'driver_id',
        'compensation_type_snapshot',
        'days',
        'rate_snapshot',
        'amount',
        'configured_max_days_snapshot',
        'rate_id',
        'entry_date',
        'notes',
        'posting_status',
        'journal_entry_id',
        'payment_journal_entry_id',
        'paid_amount',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'compensation_type_snapshot' => DriverCompensationType::class,
            'rate_snapshot' => 'decimal:2',
            'amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'entry_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DriverCompensationEntry $entry): void {
            if (empty($entry->uuid)) {
                $entry->uuid = (string) Str::uuid();
            }
        });
    }

    protected static function newFactory(): DriverCompensationEntryFactory
    {
        return DriverCompensationEntryFactory::new();
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function rate(): BelongsTo
    {
        return $this->belongsTo(DriverCompensationRate::class, 'rate_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
