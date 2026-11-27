<?php

namespace App\Domain\Shared\Models;

use App\Domain\Shared\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * Base model for tenant-owned rows. Concrete domain models extend this from Phase 1.
 */
abstract class CompanyScopedModel extends Model
{
    use BelongsToCompany;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
    ];
}
