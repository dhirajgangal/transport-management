<?php

namespace App\Domain\SaaS\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property string $provider
 * @property string|null $provider_reference
 * @property string $currency
 * @property string $amount
 * @property string $status
 * @property Carbon|null $verified_at
 */
class SaasPaymentAttempt extends CompanyScopedModel
{
    protected $table = 'saas_payment_attempts';

    protected $fillable = [
        'uuid', 'company_id', 'saas_subscription_id', 'saas_invoice_id', 'provider',
        'provider_reference', 'currency', 'amount', 'status', 'failure_code',
        'request_payload', 'verified_payload', 'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'request_payload' => 'array',
            'verified_payload' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (SaasPaymentAttempt $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }
}
