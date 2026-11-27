<?php

namespace App\Domain\SaaS\Models;

use Illuminate\Database\Eloquent\Model;

class SaasPaymentProviderEvent extends Model
{
    protected $table = 'saas_payment_provider_events';

    protected $fillable = [
        'provider', 'event_id', 'event_type', 'signature_status', 'payload',
        'saas_payment_attempt_id', 'processing_status', 'error_code',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }
}
