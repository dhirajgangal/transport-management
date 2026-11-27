<?php

namespace Tests\Support;

use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\ExpenseCategory;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Services\DriverAssignmentService;
use App\Domain\Fuel\Models\FuelPump;
use App\Domain\Fuel\Services\FuelPumpRateService;
use App\Domain\Parties\Models\Party;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\TenantContext;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;

trait OperationsTestHelpers
{
    /**
     * @return array{
     *     company: Company,
     *     owner: User,
     *     staff: User,
     *     driverUser: User,
     *     vehicle: Vehicle,
     *     driver: Driver,
     *     pump: FuelPump,
     *     party: Party,
     *     category: ExpenseCategory
     * }
     */
    protected function seedOperationalFleet(string $prefix = 'OP'): array
    {
        $tenant = $this->createTenantWithRoles($prefix);
        app(TenantContext::class)->set($tenant['company']->id, null, TenantRole::Owner->value);

        $vehicle = Vehicle::factory()->create([
            'company_id' => $tenant['company']->id,
            'opening_odometer' => '1000.0',
            'current_odometer' => '1000.0',
        ]);

        $driver = Driver::factory()->create([
            'company_id' => $tenant['company']->id,
            'user_id' => $tenant['driver']->id,
            'mobile' => $tenant['driver']->mobile,
        ]);

        app(DriverAssignmentService::class)->assign($vehicle, $driver, $tenant['owner']);

        $pump = FuelPump::factory()->create([
            'company_id' => $tenant['company']->id,
            'current_diesel_rate' => '90.00',
        ]);

        app(FuelPumpRateService::class)->addRate(
            $pump,
            '90.00',
            Carbon::now()->subDay(),
            $tenant['owner'],
        );

        $party = Party::factory()->create(['company_id' => $tenant['company']->id]);
        $category = ExpenseCategory::factory()->create(['company_id' => $tenant['company']->id]);

        return [
            'company' => $tenant['company'],
            'owner' => $tenant['owner'],
            'staff' => $tenant['staff'],
            'driverUser' => $tenant['driver'],
            'vehicle' => $vehicle->fresh(),
            'driver' => $driver,
            'pump' => $pump->fresh(),
            'party' => $party,
            'category' => $category,
        ];
    }

    /**
     * @param  array<string, string>  $extraHeaders
     */
    protected function asOwnerJson(
        array $ctx,
        string $method,
        string $uri,
        array $data = [],
        array $extraHeaders = [],
    ): TestResponse {
        $this->actingAsMobile($ctx['owner'], $ctx['company'], TenantRole::Owner);

        return $this->withHeaders(array_merge([
            'X-Company-Id' => (string) $ctx['company']->id,
        ], $extraHeaders))->json($method, $uri, $data);
    }

    /**
     * @param  array<string, string>  $extraHeaders
     */
    protected function asStaffJson(
        array $ctx,
        string $method,
        string $uri,
        array $data = [],
        array $extraHeaders = [],
    ): TestResponse {
        $this->actingAsMobile($ctx['staff'], $ctx['company'], TenantRole::OfficeStaff);

        return $this->withHeaders(array_merge([
            'X-Company-Id' => (string) $ctx['company']->id,
        ], $extraHeaders))->json($method, $uri, $data);
    }

    /**
     * @param  array<string, string>  $extraHeaders
     */
    protected function asDriverJson(
        array $ctx,
        string $method,
        string $uri,
        array $data = [],
        array $extraHeaders = [],
    ): TestResponse {
        $this->actingAsMobile($ctx['driverUser'], $ctx['company'], TenantRole::Driver);

        return $this->withHeaders(array_merge([
            'X-Company-Id' => (string) $ctx['company']->id,
        ], $extraHeaders))->json($method, $uri, $data);
    }
}
