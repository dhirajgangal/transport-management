<?php

namespace App\Domain\SaaS\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property string $invoice_number
 * @property string $currency
 * @property string $subtotal
 * @property string $total
 * @property string $status
 * @property Carbon|null $issued_at
 * @property Carbon|null $due_at
 * @property Carbon|null $paid_at
 */
class SaasInvoice extends CompanyScopedModel
{
    protected $table = 'saas_invoices';

    protected $fillable = [
        'uuid', 'company_id', 'saas_subscription_id', 'invoice_number', 'currency',
        'subtotal', 'tax_total', 'total', 'status', 'issued_at', 'due_at', 'paid_at',
        'price_snapshot', 'meta',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
            'issued_at' => 'datetime',
            'due_at' => 'datetime',
            'paid_at' => 'datetime',
            'price_snapshot' => 'array',
            'meta' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (SaasInvoice $row): void {
            if (empty($row->uuid)) {
                $row->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return HasMany<SaasInvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SaasInvoiceLine::class, 'saas_invoice_id');
    }
}
