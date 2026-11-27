<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonthlyClosingCheck extends CompanyScopedModel
{
    protected $fillable = [
        'company_id',
        'monthly_closing_id',
        'check_code',
        'severity',
        'status',
        'source_type',
        'source_id',
        'message',
        'impact',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
        ];
    }

    public function closing(): BelongsTo
    {
        return $this->belongsTo(MonthlyClosing::class, 'monthly_closing_id');
    }
}
