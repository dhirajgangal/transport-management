<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Enums\AccountClassification;
use App\Domain\Accounting\Enums\NormalBalance;
use App\Domain\Shared\Models\CompanyScopedModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Account extends CompanyScopedModel
{
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'uuid',
        'code',
        'name',
        'name_hi',
        'name_gu',
        'classification',
        'cash_kind',
        'normal_balance',
        'is_system',
        'is_postable',
        'is_active',
        'parent_account_id',
        'description',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'classification' => AccountClassification::class,
            'normal_balance' => NormalBalance::class,
            'is_system' => 'boolean',
            'is_postable' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Account $account): void {
            if (empty($account->uuid)) {
                $account->uuid = (string) Str::uuid();
            }
        });
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_account_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_account_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class, 'account_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
