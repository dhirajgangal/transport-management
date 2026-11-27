<?php

namespace Tests\Feature\Mobile;

use App\Domain\Accounting\Models\VehicleFixedExpense;
use App\Domain\Fleet\Services\DriverCompensationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class Phase9MobileReadinessTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_approval_queue_rates_movements_and_fleet_basis_are_reads(): void
    {
        $ctx = $this->seedOperationalFleet('P9');
        app(DriverCompensationService::class)->seedCompanyDefaults($ctx['company']->id, $ctx['owner']);

        $this->asStaffJson($ctx, 'POST', '/api/v1/accounting/vehicle-fixed-expenses/enter', [
            'vehicle_id' => $ctx['vehicle']->id,
            'expense_code' => 'daily_other',
            'expense_date' => now()->toDateString(),
            'amount' => '750.00',
        ])->assertCreated();

        $this->asStaffJson($ctx, 'GET', '/api/v1/accounting/vehicle-fixed-expenses')->assertForbidden();

        $listed = $this->asOwnerJson($ctx, 'GET', '/api/v1/accounting/vehicle-fixed-expenses')->assertOk();
        $this->assertSame('draft', $listed->json('data.vehicle_fixed_expenses.0.status'));
        $this->assertSame('750.00', $listed->json('data.vehicle_fixed_expenses.0.amount'));
        $this->assertNull($listed->json('data.vehicle_fixed_expenses.0.journal_entry_id'));
        $this->assertSame('not_performed', $listed->json('data.posting'));
        $this->assertSame(1, VehicleFixedExpense::query()->where('status', 'draft')->count());

        $rates = $this->asOwnerJson($ctx, 'GET', '/api/v1/driver-compensation/rates')->assertOk();
        $this->assertSame('900.00', $rates->json('data.suggested_seed_defaults.salaried_daily_allowance'));
        $this->assertSame('1400.00', $rates->json('data.suggested_seed_defaults.daily_rate_wage'));
        $stored = collect($rates->json('data.compensation_rates'))->firstWhere('is_company_default', true);
        $this->assertNotNull($stored);
        $this->assertContains($stored['daily_allowance_amount'] ?? $stored['daily_wage_amount'], ['900.00', '1400.00', null]);

        $this->asDriverJson($ctx, 'GET', '/api/v1/driver-compensation/rates?driver_id=999999')->assertForbidden();
        $own = $this->asDriverJson($ctx, 'GET', '/api/v1/driver-compensation/rates')->assertOk();
        $this->assertTrue(collect($own->json('data.compensation_rates'))->every(
            fn (array $row): bool => $row['is_company_default'] === true || $row['driver_id'] === $ctx['driver']->id
        ));

        $this->asOwnerJson($ctx, 'POST', '/api/v1/fuel-tank-movements', [
            'vehicle_id' => $ctx['vehicle']->id,
            'movement_type' => 'drain',
            'litres' => '10.000',
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();
        $movements = $this->asOwnerJson($ctx, 'GET', '/api/v1/fuel-tank-movements?vehicle_id='.$ctx['vehicle']->id)->assertOk();
        $this->assertSame('drain', $movements->json('data.fuel_tank_movements.0.movement_type'));
        $this->assertSame('10.000', $movements->json('data.fuel_tank_movements.0.litres'));
        $this->assertNull($movements->json('data.fuel_tank_movements.0.opening_tank_litres'));

        $this->asOwnerJson($ctx, 'GET', '/api/v1/mileage-reports/fleet')->assertUnprocessable();
        $fleet = $this->asOwnerJson($ctx, 'GET', '/api/v1/mileage-reports/fleet?basis=actual')->assertOk();
        $this->assertFalse($fleet->json('data.fleet_mileage_report.actual_and_estimated_combined'));
        $this->assertSame('actual', $fleet->json('data.fleet_mileage_report.basis'));
        $this->assertNull($fleet->json('data.fleet_mileage_report.measurement_method_default'));
        $this->assertSame('pending', $fleet->json('data.fleet_mileage_report.cross_month_allocation_policy'));
        $this->asDriverJson($ctx, 'GET', '/api/v1/mileage-reports/fleet?basis=actual')->assertForbidden();
    }
}
