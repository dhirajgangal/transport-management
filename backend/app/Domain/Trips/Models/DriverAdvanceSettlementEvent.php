<?php

namespace App\Domain\Trips\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use App\Domain\Trips\Enums\DriverAdvanceEventType;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverAdvanceSettlementEvent extends CompanyScopedModel
{
    public $timestamps = false;

    protected $fillable = [
        'company_id',
        'settlement_id',
        'event_type',
        'amount',
        'payment_mode', 'journal_entry_id', 'payment_account_id',
        'event_date',
        'trip_advance_id',
        'trip_expense_id',
        'notes',
        'created_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'event_type' => DriverAdvanceEventType::class,
            'amount' => 'decimal:2',
            'event_date' => 'date',
            'created_at' => 'datetime',
        ];
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(DriverAdvanceSettlement::class, 'settlement_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
