<?php

namespace App\Domain\Tenancy\Models;

use App\Domain\Shared\Models\CompanyScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CompanyBranch extends CompanyScopedModel
{
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'name',
        'code',
        'city',
        'address',
        'contact_mobile',
        'is_head_office',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'is_head_office' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
