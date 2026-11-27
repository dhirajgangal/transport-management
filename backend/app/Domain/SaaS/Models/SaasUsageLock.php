<?php

namespace App\Domain\SaaS\Models;

use App\Domain\Shared\Models\CompanyScopedModel;

class SaasUsageLock extends CompanyScopedModel
{
    protected $table = 'saas_usage_locks';

    protected $fillable = ['company_id', 'resource'];
}
