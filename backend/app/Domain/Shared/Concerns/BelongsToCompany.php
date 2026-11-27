<?php

namespace App\Domain\Shared\Concerns;

use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Tenant isolation helper. Applied to all company-scoped models from Phase 1 onward.
 *
 * @mixin Model
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $builder): void {
            $companyId = app(TenantContext::class)->companyId();

            if ($companyId === null) {
                // Fail closed: without tenant context, return no rows for tenant models.
                $builder->whereRaw('1 = 0');

                return;
            }

            $builder->where(
                $builder->getModel()->getTable().'.company_id',
                $companyId,
            );
        });

        static::creating(function (Model $model): void {
            if ($model->getAttribute('company_id') !== null) {
                return;
            }

            $companyId = app(TenantContext::class)->companyId();

            if ($companyId === null) {
                throw new \RuntimeException('Cannot create tenant-scoped record without company context.');
            }

            $model->setAttribute('company_id', $companyId);
        });
    }
}
