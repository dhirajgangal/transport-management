<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\OnlineTollPaymentMode;
use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property int $vehicle_id
 * @property OnlineTollPaymentMode $payment_mode
 * @property string $amount
 * @property int|null $journal_entry_id
 */
class OnlineTollPayment extends CompanyScopedModel
{
    protected $fillable = [
        'company_id', 'uuid', 'client_uuid', 'vehicle_id', 'trip_id', 'trip_expense_id',
        'fastag_account_id', 'payment_mode', 'payment_date', 'amount', 'payment_account_id',
        'status', 'journal_entry_id', 'external_reference', 'notes', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'payment_mode' => OnlineTollPaymentMode::class,
            'payment_date' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (OnlineTollPayment $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }
}
