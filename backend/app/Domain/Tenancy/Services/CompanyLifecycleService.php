<?php

namespace App\Domain\Tenancy\Services;

use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class CompanyLifecycleService
{
    public function __construct(
        private readonly AccessRevoker $accessRevoker,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function activate(Company $company, User $actor): Company
    {
        return $this->transition($company, $actor, CompanyStatus::Active, 'platform.company.activated');
    }

    public function suspend(Company $company, User $actor, ?string $reason = null): Company
    {
        return DB::transaction(function () use ($company, $actor, $reason) {
            if ($company->status === CompanyStatus::Suspended) {
                return $company;
            }

            $company->forceFill([
                'status' => CompanyStatus::Suspended,
                'suspended_at' => now(),
                'suspended_reason' => $reason,
                'suspended_by' => $actor->id,
            ])->save();

            // Wipe member device tokens so suspended tenants cannot keep calling APIs.
            $revoked = $this->accessRevoker->revokeAllMemberTokens($company);

            $this->auditLogger->log(
                'platform.company.suspended',
                $actor,
                $company->id,
                $company,
                ['reason' => $reason, 'tokens_revoked' => $revoked],
            );

            return $company->fresh();
        });
    }

    public function reactivate(Company $company, User $actor): Company
    {
        if ($company->status !== CompanyStatus::Suspended && $company->status !== CompanyStatus::Expired) {
            throw new InvalidArgumentException('Only suspended or expired companies can be reactivated.');
        }

        return DB::transaction(function () use ($company, $actor) {
            $company->forceFill([
                'status' => CompanyStatus::Active,
                'suspended_at' => null,
                'suspended_reason' => null,
                'suspended_by' => null,
            ])->save();

            $this->auditLogger->log(
                'platform.company.reactivated',
                $actor,
                $company->id,
                $company,
            );

            return $company->fresh();
        });
    }

    private function transition(
        Company $company,
        User $actor,
        CompanyStatus $status,
        string $action,
    ): Company {
        return DB::transaction(function () use ($company, $actor, $status, $action) {
            $company->forceFill([
                'status' => $status,
                'suspended_at' => null,
                'suspended_reason' => null,
                'suspended_by' => null,
            ])->save();

            $this->auditLogger->log($action, $actor, $company->id, $company);

            return $company->fresh();
        });
    }
}
