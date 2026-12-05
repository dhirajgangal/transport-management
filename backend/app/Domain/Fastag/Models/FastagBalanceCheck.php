<?php

namespace App\Domain\Fastag\Models;

use App\Domain\Shared\Models\CompanyScopedModel;

class FastagBalanceCheck extends CompanyScopedModel
{
    protected $fillable = [
        'company_id', 'fastag_account_id', 'as_of_date', 'provider_balance', 'book_balance', 'difference',
        'evidence_reference', 'attachment_id', 'note', 'created_by',
    ];

    protected function casts(): array
    {
        return ['as_of_date' => 'date', 'provider_balance' => 'decimal:2', 'book_balance' => 'decimal:2', 'difference' => 'decimal:2'];
    }
}
