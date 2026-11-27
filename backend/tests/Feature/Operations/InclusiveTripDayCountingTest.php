<?php

namespace Tests\Feature\Operations;

use App\Domain\Fleet\Enums\DriverCompensationType;
use App\Domain\Fleet\Services\DriverCompensationService;
use App\Domain\Fleet\Support\InclusiveTripDayCounter;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * ADR-040 client clarifications: inclusive days + salaried allowance additive to salary.
 */
class InclusiveTripDayCountingTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_inclusive_calendar_days_same_day_and_mon_wed(): void
    {
        $counter = new InclusiveTripDayCounter;
        $this->assertSame(1, $counter->count('2026-11-23', '2026-11-23'));
        $this->assertSame(3, $counter->count('2026-11-23', '2026-11-25')); // Mon–Wed
        $this->assertSame(10, $counter->count('2026-11-01', '2026-11-10'));
    }

    public function test_rejects_invalid_date_range(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new InclusiveTripDayCounter)->count('2026-11-25', '2026-11-23');
    }

    public function test_quote_from_departure_return_and_salaried_additive_flag(): void
    {
        $ctx = $this->seedOperationalFleet('DAY');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        app(DriverCompensationService::class)->seedCompanyDefaults($ctx['company']->id, $ctx['owner']);
        $ctx['driver']->forceFill([
            'compensation_type' => DriverCompensationType::SalariedDriver->value,
            'salary_type' => 'monthly',
            'salary_amount' => '15000.00',
        ])->save();

        $quote = $this->asOwnerJson($ctx, 'POST', '/api/v1/driver-compensation/quote', [
            'driver_id' => $ctx['driver']->id,
            'departure_date' => '2026-11-01',
            'return_date' => '2026-11-10',
        ])->assertOk()->json('data.compensation_quote');

        $this->assertSame(10, $quote['days']);
        $this->assertSame('900.00', $quote['rate']);
        $this->assertSame('9000.00', $quote['amount']);
        $this->assertTrue($quote['additive_to_monthly_salary']);
        // Monthly salary remains independent: 15000 + 9000 = 24000 total compensation concept.
        $this->assertSame('24000.00', Money::add('15000.00', $quote['amount']));
    }

    public function test_daily_rate_uses_inclusive_days_without_seven_day_cap(): void
    {
        $ctx = $this->seedOperationalFleet('DDR');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        app(DriverCompensationService::class)->seedCompanyDefaults($ctx['company']->id, $ctx['owner']);
        $ctx['driver']->forceFill([
            'compensation_type' => DriverCompensationType::DailyRateDriver->value,
        ])->save();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/driver-compensation/quote', [
            'driver_id' => $ctx['driver']->id,
            'departure_date' => '2026-11-01',
            'return_date' => '2026-11-15',
        ])
            ->assertOk()
            ->assertJsonPath('data.compensation_quote.days', 15)
            ->assertJsonPath('data.compensation_quote.rate', '1400.00')
            ->assertJsonPath('data.compensation_quote.amount', '21000.00')
            ->assertJsonPath('data.compensation_quote.additive_to_monthly_salary', false);
    }

    public function test_mismatched_explicit_days_and_range_rejected(): void
    {
        $ctx = $this->seedOperationalFleet('DMX');
        app(TenantContext::class)->set($ctx['company']->id, null, TenantRole::Owner->value);
        app(DriverCompensationService::class)->seedCompanyDefaults($ctx['company']->id, $ctx['owner']);
        $ctx['driver']->forceFill([
            'compensation_type' => DriverCompensationType::SalariedDriver->value,
        ])->save();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/driver-compensation/quote', [
            'driver_id' => $ctx['driver']->id,
            'days' => 2,
            'departure_date' => '2026-11-01',
            'return_date' => '2026-11-10',
        ])->assertStatus(422);
    }
}
