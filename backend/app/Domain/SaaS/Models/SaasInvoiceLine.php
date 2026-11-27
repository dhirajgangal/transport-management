<?php

namespace App\Domain\SaaS\Models;

use Illuminate\Database\Eloquent\Model;

class SaasInvoiceLine extends Model
{
    protected $table = 'saas_invoice_lines';

    protected $fillable = [
        'saas_invoice_id', 'description', 'quantity', 'unit_amount', 'line_total', 'meta',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'unit_amount' => 'decimal:2',
            'line_total' => 'decimal:2',
            'meta' => 'array',
        ];
    }
}
