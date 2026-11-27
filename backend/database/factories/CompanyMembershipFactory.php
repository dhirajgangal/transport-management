<?php

namespace Database\Factories;

use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompanyMembership>
 */
class CompanyMembershipFactory extends Factory
{
    protected $model = CompanyMembership::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'user_id' => User::factory(),
            'role' => TenantRole::OfficeStaff,
            'status' => MembershipStatus::Active,
            'accepted_at' => now(),
        ];
    }

    public function owner(): static
    {
        return $this->state(fn () => ['role' => TenantRole::Owner]);
    }

    public function driver(): static
    {
        return $this->state(fn () => ['role' => TenantRole::Driver]);
    }
}
