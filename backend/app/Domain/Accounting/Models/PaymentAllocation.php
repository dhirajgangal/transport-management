<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\DocumentStatus;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Support\Str;

/**
 * @property string $amount
 * @property DocumentStatus $status
 */
class PaymentAllocation extends CompanyScopedModel
{
    protected $fillable = [
        'company_id', 'uuid', 'source_type', 'source_id', 'target_type', 'target_id',
        'amount', 'status', 'journal_entry_id', 'notes', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => DocumentStatus::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (PaymentAllocation $model): void {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }
}
