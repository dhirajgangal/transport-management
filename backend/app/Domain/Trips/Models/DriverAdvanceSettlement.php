<?php

namespace App\Domain\Trips\Models;

use App\Domain\Fleet\Models\Driver;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Domain\Trips\Enums\DriverAdvanceSettlementStatus;
use App\Models\User;
use Database\Factories\DriverAdvanceSettlementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class DriverAdvanceSettlement extends CompanyScopedModel
{
    /** @use HasFactory<DriverAdvanceSettlementFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'uuid',
        'trip_id',
        'driver_id',
        'total_advance_amount',
        'total_actual_expense_amount',
        'utilized_amount',
        'returned_amount',
        'reimbursement_payable_amount',
        'outstanding_amount',
        'status',
        'missing_settlement_evidence',
        'posting_status',
        'utilization_journal_entry_id',
        'return_journal_entry_id',
        'reimbursement_accrual_journal_entry_id',
        'workbook_result_amount',
        'imported_advance_amount',
        'verified_expense_amount',
        'reconciled_accounting_result',
        'unresolved_difference_amount',
        'notes',
        'settled_at',
        'settled_by',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'total_advance_amount' => 'decimal:2',
            'total_actual_expense_amount' => 'decimal:2',
            'utilized_amount' => 'decimal:2',
            'returned_amount' => 'decimal:2',
            'reimbursement_payable_amount' => 'decimal:2',
            'outstanding_amount' => 'decimal:2',
            'workbook_result_amount' => 'decimal:2',
            'imported_advance_amount' => 'decimal:2',
            'verified_expense_amount' => 'decimal:2',
            'reconciled_accounting_result' => 'decimal:2',
            'unresolved_difference_amount' => 'decimal:2',
            'status' => DriverAdvanceSettlementStatus::class,
            'missing_settlement_evidence' => 'boolean',
            'settled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DriverAdvanceSettlement $settlement): void {
            if (empty($settlement->uuid)) {
                $settlement->uuid = (string) Str::uuid();
            }
        });
    }

    protected static function newFactory(): DriverAdvanceSettlementFactory
    {
        return DriverAdvanceSettlementFactory::new();
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(DriverAdvanceSettlementEvent::class, 'settlement_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
