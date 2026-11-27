<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\RecognitionStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property string $freight_amount
 * @property string $recognized_amount
 * @property string $allocated_amount
 * @property string $outstanding_amount
 * @property Carbon|string $accounting_date
 * @property Carbon|string|null $due_date
 * @property RecognitionStatus $recognition_status
 * @property-read JournalEntry|null $journalEntry
 */
class Receivable extends CompanyScopedModel
{
    use SoftDeletes;

    protected $fillable = [
        'company_id', 'uuid', 'party_id', 'trip_id', 'trip_load_id', 'vehicle_id',
        'freight_amount', 'recognized_amount', 'allocated_amount', 'outstanding_amount',
        'accounting_date', 'due_date', 'recognition_status', 'source_type', 'source_id',
        'journal_entry_id', 'notes', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'freight_amount' => 'decimal:2',
            'recognized_amount' => 'decimal:2',
            'allocated_amount' => 'decimal:2',
            'outstanding_amount' => 'decimal:2',
            'accounting_date' => 'date',
            'due_date' => 'date',
            'recognition_status' => RecognitionStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Receivable $model): void {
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
