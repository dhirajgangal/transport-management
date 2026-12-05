<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property string $amount
 * @property string $allocated_amount
 * @property string $outstanding_amount
 * @property bool $affects_payable
 * @property Carbon|string $accounting_date
 * @property-read JournalEntry|null $journalEntry
 */
class Payable extends CompanyScopedModel
{
    use SoftDeletes;

    protected $fillable = [
        'company_id', 'uuid', 'fuel_pump_id', 'diesel_entry_id', 'vehicle_id', 'trip_id',
        'payable_type', 'payment_mode', 'affects_payable', 'amount', 'allocated_amount',
        'outstanding_amount', 'accounting_date', 'due_date', 'status', 'source_type', 'source_id',
        'journal_entry_id', 'notes', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'affects_payable' => 'boolean',
            'amount' => 'decimal:2',
            'allocated_amount' => 'decimal:2',
            'outstanding_amount' => 'decimal:2',
            'accounting_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Payable $model): void {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
