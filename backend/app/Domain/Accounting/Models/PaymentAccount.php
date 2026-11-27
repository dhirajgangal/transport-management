<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\PaymentAccountType;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class PaymentAccount extends CompanyScopedModel
{
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'uuid',
        'name',
        'account_type',
        'gl_account_id',
        'currency',
        'status',
        'bank_name',
        'masked_account_number',
        'ifsc_masked',
        'is_default',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'account_type' => PaymentAccountType::class,
            'is_default' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (PaymentAccount $account): void {
            if (empty($account->uuid)) {
                $account->uuid = (string) Str::uuid();
            }
        });
    }

    public function glAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'gl_account_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
