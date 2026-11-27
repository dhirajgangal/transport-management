<?php

namespace App\Domain\Tenancy\Services;

/**
 * Request/worker-scoped active company context.
 * Never trust raw request headers alone — Phase 1 will bind this only after
 * verifying membership for the authenticated user.
 */
final class TenantContext
{
    private ?int $companyId = null;

    private ?int $membershipId = null;

    private ?string $role = null;

    public function set(?int $companyId, ?int $membershipId = null, ?string $role = null): void
    {
        $this->companyId = $companyId;
        $this->membershipId = $membershipId;
        $this->role = $role;
    }

    public function companyId(): ?int
    {
        return $this->companyId;
    }

    public function membershipId(): ?int
    {
        return $this->membershipId;
    }

    public function role(): ?string
    {
        return $this->role;
    }

    public function hasCompany(): bool
    {
        return $this->companyId !== null;
    }

    /**
     * Mandatory for queue workers / long-lived processes between jobs.
     */
    public function clear(): void
    {
        $this->companyId = null;
        $this->membershipId = null;
        $this->role = null;
    }
}
