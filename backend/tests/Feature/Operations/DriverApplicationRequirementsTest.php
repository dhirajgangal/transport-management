<?php

namespace Tests\Feature\Operations;

use App\Domain\Fleet\Enums\DriverCompensationType;
use App\Domain\Fleet\Models\ExpenseCategory;
use App\Domain\Fleet\Services\DriverCompensationService;
use App\Domain\Fleet\Services\ExpenseCategorySeederService;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class DriverApplicationRequirementsTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_driver_compensation_types_and_historical_rate_calculation(): void
    {
        $ctx = $this->seedOperationalFleet('DC');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        app(DriverCompensationService::class)->seedCompanyDefaults($ctx['company']->id, $ctx['owner']);

        $defaults = DriverCompensationService::suggestedSeedDefaults();
        $this->assertSame('900.00', $defaults['salaried_daily_allowance']);
        $this->assertSame('1400.00', $defaults['daily_rate_wage']);

        $ctx['driver']->forceFill([
            'compensation_type' => DriverCompensationType::SalariedDriver->value,
            'salary_type' => 'monthly',
            'salary_amount' => '18000.00',
        ])->save();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/driver-compensation/rates', [
            'driver_id' => $ctx['driver']->id,
            'compensation_type' => 'salaried_driver',
            'daily_allowance_amount' => '950.00',
            'effective_from' => now()->toDateString(),
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/driver-compensation/quote', [
            'driver_id' => $ctx['driver']->id,
            'days' => 3,
        ])
            ->assertOk()
            ->assertJsonPath('data.compensation_quote.rate', '950.00')
            ->assertJsonPath('data.compensation_quote.amount', '2850.00');

        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '1000.00',
        ])->assertCreated()->json('data.trip.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/compensation-entries", [
            'days' => 2,
            'client_uuid' => '11111111-1111-1111-1111-111111111111',
        ])
            ->assertCreated()
            ->assertJsonPath('data.compensation_entry.amount', '1900.00')
            ->assertJsonPath('data.compensation_entry.rate_snapshot', '950.00');

        // ADR-037 / B-DRV-01: no seven-day cap — 10 and 15 days calculate fully.
        $this->asOwnerJson($ctx, 'POST', '/api/v1/driver-compensation/quote', [
            'driver_id' => $ctx['driver']->id,
            'days' => 10,
        ])
            ->assertOk()
            ->assertJsonPath('data.compensation_quote.amount', '9500.00');

        $this->asOwnerJson($ctx, 'POST', '/api/v1/driver-compensation/quote', [
            'driver_id' => $ctx['driver']->id,
            'days' => 15,
        ])
            ->assertOk()
            ->assertJsonPath('data.compensation_quote.amount', '14250.00');
    }

    public function test_company_default_rates_and_daily_rate_multi_day(): void
    {
        $ctx = $this->seedOperationalFleet('DR');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        app(DriverCompensationService::class)->seedCompanyDefaults($ctx['company']->id, $ctx['owner']);

        $ctx['driver']->forceFill([
            'compensation_type' => DriverCompensationType::DailyRateDriver->value,
        ])->save();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/driver-compensation/quote', [
            'driver_id' => $ctx['driver']->id,
            'days' => 7,
        ])
            ->assertOk()
            ->assertJsonPath('data.compensation_quote.rate', '1400.00')
            ->assertJsonPath('data.compensation_quote.amount', '9800.00');

        $this->asOwnerJson($ctx, 'POST', '/api/v1/driver-compensation/quote', [
            'driver_id' => $ctx['driver']->id,
            'days' => 15,
        ])
            ->assertOk()
            ->assertJsonPath('data.compensation_quote.amount', '21000.00');

        $salaried = $this->seedOperationalFleet('DS');
        app(TenantContext::class)->set($salaried['company']->id, null, TenantRole::Owner->value);
        app(DriverCompensationService::class)->seedCompanyDefaults($salaried['company']->id, $salaried['owner']);
        $salaried['driver']->forceFill([
            'compensation_type' => DriverCompensationType::SalariedDriver->value,
        ])->save();

        $this->asOwnerJson($salaried, 'POST', '/api/v1/driver-compensation/quote', [
            'driver_id' => $salaried['driver']->id,
            'days' => 15,
        ])
            ->assertOk()
            ->assertJsonPath('data.compensation_quote.rate', '900.00')
            ->assertJsonPath('data.compensation_quote.amount', '13500.00');
    }

    public function test_greasing_and_driver_travel_fare_categories(): void
    {
        $ctx = $this->seedOperationalFleet('GF');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        app(ExpenseCategorySeederService::class)->seedDefaultsForCompany($ctx['company']->id);

        $greasing = ExpenseCategory::query()->where('code', 'greasing')->firstOrFail();
        $travel = ExpenseCategory::query()->where('code', 'ticket_fare')->firstOrFail();
        $this->assertSame('Greasing expense', $greasing->name);
        $this->assertSame('Driver Home-to-Truck Travel Fare', $travel->name);
        $this->assertSame('ગ્રીસ ફોડાય', __('expense_categories.greasing', [], 'gu'));
        $this->assertSame('ટિકિટ ભાડું', __('expense_categories.ticket_fare', [], 'gu'));

        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '500.00',
        ])->assertCreated()->json('data.trip.id');

        foreach (['100.00', '150.00'] as $i => $amount) {
            $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', [
                'trip_id' => $tripId,
                'expense_category_id' => $greasing->id,
                'amount' => $amount,
                'expense_date' => now()->toDateString(),
                'client_uuid' => sprintf('44444444-4444-4444-4444-44444444444%d', $i),
            ])->assertCreated();
        }

        $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', [
            'trip_id' => $tripId,
            'expense_category_id' => $travel->id,
            'amount' => '320.00',
            'expense_date' => now()->toDateString(),
            'notes' => 'Home to truck bus fare',
            'client_uuid' => '55555555-5555-5555-5555-555555555555',
        ])->assertCreated();

        $preview = $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}/contribution-preview")
            ->assertOk()
            ->json('data.contribution_preview');

        // Shared expenses counted once on parent trip (ADR-034).
        $this->assertSame('570.00', $preview['actual_expense_amount']);
    }

    public function test_repeated_expenses_same_category_and_idempotent_retry(): void
    {
        $ctx = $this->seedOperationalFleet('RE');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        app(ExpenseCategorySeederService::class)->seedDefaultsForCompany($ctx['company']->id);

        $loading = ExpenseCategory::query()->where('code', 'loading_labour')->firstOrFail();
        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '500.00',
        ])->assertCreated()->json('data.trip.id');

        for ($i = 0; $i < 4; $i++) {
            $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', [
                'trip_id' => $tripId,
                'expense_category_id' => $loading->id,
                'amount' => '100.00',
                'expense_date' => now()->toDateString(),
                'client_uuid' => sprintf('22222222-2222-2222-2222-22222222222%d', $i),
            ])->assertCreated();
        }

        $this->asOwnerJson($ctx, 'GET', '/api/v1/trip-expenses?trip_id='.$tripId)
            ->assertOk()
            ->assertJsonCount(4, 'data.trip_expenses');

        $headers = ['Idempotency-Key' => 'expense-retry-1'];
        $payload = [
            'trip_id' => $tripId,
            'expense_category_id' => $loading->id,
            'amount' => '150.00',
            'expense_date' => now()->toDateString(),
            'client_uuid' => '33333333-3333-3333-3333-333333333333',
        ];

        $first = $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', $payload, $headers)->assertCreated();
        $second = $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', $payload, $headers)->assertCreated();
        $this->assertSame($first->json('data.trip_expense.id'), $second->json('data.trip_expense.id'));
    }

    public function test_optional_estimated_weight_and_freight_null_vs_zero(): void
    {
        $ctx = $this->seedOperationalFleet('OF');

        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
        ])->assertCreated()->json('data.trip.id');

        $missing = $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/loads", [
            'party_id' => $ctx['party']->id,
            'estimated_weight' => '18.500',
            'estimated_weight_unit' => 'MT',
        ])->assertCreated()->json('data.load');

        $this->assertNull($missing['freight_amount']);
        $this->assertFalse($missing['freight_amount_is_set']);
        $this->assertSame('18.500', $missing['estimated_weight']);

        $zero = $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/loads", [
            'party_id' => $ctx['party']->id,
            'freight_basis' => 'fixed',
            'freight_amount' => '0.00',
        ])->assertCreated()->json('data.load');

        $this->assertSame('0.00', $zero['freight_amount']);
        $this->assertTrue($zero['freight_amount_is_set']);
    }

    public function test_driver_can_echo_own_load_freight_but_not_profit(): void
    {
        $ctx = $this->seedOperationalFleet('DF');

        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '1000.00',
        ])->assertCreated()->json('data.trip.id');

        $load = $this->asDriverJson($ctx, 'POST', "/api/v1/trips/{$tripId}/loads", [
            'freight_basis' => 'fixed',
            'freight_amount' => '2500.00',
            'estimated_weight' => '12.000',
        ])->assertCreated()->json('data.load');

        $this->assertSame('2500.00', $load['freight_amount']);

        $trip = $this->asDriverJson($ctx, 'GET', "/api/v1/trips/{$tripId}")
            ->assertOk()
            ->json('data.trip');
        $this->assertArrayNotHasKey('freight_amount', $trip);

        $this->asDriverJson($ctx, 'GET', "/api/v1/trips/{$tripId}/profit-preview")
            ->assertForbidden();
    }

    public function test_driver_authorization_and_cross_company_isolation(): void
    {
        $a = $this->seedOperationalFleet('XA');
        $b = $this->seedOperationalFleet('XB');

        $tripA = $this->asOwnerJson($a, 'POST', '/api/v1/trips', [
            'vehicle_id' => $a['vehicle']->id,
            'driver_id' => $a['driver']->id,
            'freight_amount' => '100.00',
        ])->assertCreated()->json('data.trip.id');

        $this->asDriverJson($b, 'POST', "/api/v1/trips/{$tripA}/loads", [
            'freight_amount' => '99.00',
            'freight_basis' => 'fixed',
        ])->assertNotFound();

        $this->actingAsMobile($b['owner'], $b['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', (string) $b['company']->id)
            ->getJson("/api/v1/trips/{$tripA}")
            ->assertNotFound();
    }

    public function test_roadside_garage_requires_description_and_other_requires_name(): void
    {
        $ctx = $this->seedOperationalFleet('RG');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        app(ExpenseCategorySeederService::class)->seedDefaultsForCompany($ctx['company']->id);

        $garage = ExpenseCategory::query()->where('code', 'roadside_garage')->firstOrFail();
        $other = ExpenseCategory::query()->where('code', 'other_driver')->firstOrFail();
        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '100.00',
        ])->assertCreated()->json('data.trip.id');

        $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', [
            'trip_id' => $tripId,
            'expense_category_id' => $garage->id,
            'amount' => '500.00',
            'expense_date' => now()->toDateString(),
        ])->assertStatus(422);

        $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', [
            'trip_id' => $tripId,
            'expense_category_id' => $garage->id,
            'amount' => '500.00',
            'expense_description' => 'Hose pipe repair',
            'expense_date' => now()->toDateString(),
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', [
            'trip_id' => $tripId,
            'expense_category_id' => $other->id,
            'amount' => '80.00',
            'expense_date' => now()->toDateString(),
        ])->assertStatus(422);

        $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', [
            'trip_id' => $tripId,
            'expense_category_id' => $other->id,
            'amount' => '80.00',
            'expense_name' => 'Rope',
            'expense_date' => now()->toDateString(),
        ])->assertCreated();
    }
}
