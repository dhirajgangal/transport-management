<?php

namespace App\Domain\Trips\Models;

use App\Domain\Fleet\Models\Driver;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Domain\Trips\Enums\AdvanceKind;
use App\Domain\Trips\Enums\AdvancePaymentMode;
use App\Models\User;
use Database\Factories\TripAdvanceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property int $trip_id
 * @property string $amount
 * @property AdvancePaymentMode $payment_mode
 */
class TripAdvance extends CompanyScopedModel
{
    /** @use HasFactory<TripAdvanceFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'uuid',
        'trip_id',
        'driver_id',
        'advance_kind',
        'amount',
        'payment_mode',
        'advance_date',
        'notes',
        'payment_account_id',
        'posting_status',
        'journal_entry_id',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'payment_mode' => AdvancePaymentMode::class,
            'advance_kind' => AdvanceKind::class,
            'advance_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (TripAdvance $advance): void {
            if (empty($advance->uuid)) {
                $advance->uuid = (string) Str::uuid();
            }
        });
    }

    protected static function newFactory(): TripAdvanceFactory
    {
        return TripAdvanceFactory::new();
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
