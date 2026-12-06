<?php

namespace App\Domain\Platform\Models;

use App\Domain\Tenancy\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlatformNotification extends Model
{
    protected $fillable = ['type', 'title', 'body', 'company_id', 'dedupe_key'];

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function reads(): HasMany
    {
        return $this->hasMany(PlatformNotificationRead::class);
    }
}
