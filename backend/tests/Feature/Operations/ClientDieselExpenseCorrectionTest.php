<?php

namespace Tests\Feature\Operations;

use App\Domain\Accounting\Services\ChartOfAccountsSeeder;
use App\Domain\Fuel\Models\FuelPumpRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/** Client UAT 001–006: diesel rate and edit, trip-linked entries, corrections of completed trips. */
class ClientDieselExpenseCorrectionTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    private function tripFor(array $ctx): int
    {
        $id = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'party_id' => $ctx['party']->id,
            'freight_amount' => '50000.00',
        ])->assertCreated()->json('data.trip.id');
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$id}/start", ['odometer_start' => '1000.0'])->assertOk();

        return (int) $id;
    }

    private function diesel(array $ctx, array $extra = []): array
    {
        return array_merge([
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'fuel_pump_id' => $ctx['pump']->id,
            'litres' => '94.000',
            'odometer_reading' => '1100.0',
            'payment_mode' => 'credit',
        ], $extra);
    }

    public function test_correcting_94_to_111_litres_moves_every_total_by_1598_once(): void
    {
        $ctx = $this->seedOperationalFleet('CD');
        $trip = $this->tripFor($ctx);
        $entry = $this->asOwnerJson($ctx, 'POST', '/api/v1/diesel-entries', $this->diesel($ctx, [
            'trip_id' => $trip, 'rate_per_litre' => '94.00', 'rate_override_reason' => 'Board rate',
        ]))->assertCreated()->assertJsonPath('data.diesel_entry.amount', '8836.00')->json('data.diesel_entry');
        $this->assertNotNull($entry['trip_number']);

        $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$trip}/contribution-preview")
            ->assertOk()->assertJsonPath('data.contribution_preview.diesel_amount', '8836.00');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$trip}/complete", ['odometer_end' => '1400.0'])->assertOk();

        // The edit screen sends the whole form back; an unchanged rate must not need a new reason.
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/diesel-entries/{$entry['id']}", $this->diesel($ctx, [
            'litres' => '111.000', 'rate_per_litre' => '94.00',
        ]))->assertOk()
            ->assertJsonPath('data.diesel_entry.amount', '10434.00')
            ->assertJsonPath('data.diesel_entry.rate_per_litre', '94.00');

        $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$trip}/contribution-preview")
            ->assertOk()->assertJsonPath('data.contribution_preview.diesel_amount', '10434.00');
        $this->asOwnerJson($ctx, 'GET', "/api/v1/diesel-entries?trip_id={$trip}")
            ->assertOk()->assertJsonCount(1, 'data.diesel_entries')
            ->assertJsonPath('data.diesel_entries.0.amount', '10434.00');
        $report = $this->asOwnerJson($ctx, 'GET', '/api/v1/reports/tables/diesel?vehicle_id='.$ctx['vehicle']->id)
            ->assertOk()->json('data');
        $this->assertStringContainsString('10434.00', json_encode($report));
        $this->assertStringContainsString((string) $entry['trip_number'], json_encode($report));
        $this->assertStringNotContainsString('8836.00', json_encode($report));

        app(ChartOfAccountsSeeder::class)->seedForCompany($ctx['company']->id);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/diesel-entries/{$entry['id']}/verify")->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/diesel-entries/{$entry['id']}/post")->assertSuccessful();
        $ledger = json_encode($this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/fuel-pumps/{$ctx['pump']->id}/ledger")->assertOk()->json());
        $this->assertStringContainsString('10434.00', $ledger);
        $this->assertStringNotContainsString('8836.00', $ledger);

        // Once in the accounts, office staff cannot change the figures; a note can still be added.
        $this->asStaffJson($ctx, 'PATCH', "/api/v1/diesel-entries/{$entry['id']}", [
            'litres' => '94.000', 'correction_reason' => 'Mistake',
        ])->assertStatus(422)->assertJsonPath('error.code', 'diesel_posted');
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/diesel-entries/{$entry['id']}", [
            'notes' => 'Bill filed', 'correction_reason' => 'Added note',
        ])->assertOk()->assertJsonPath('data.diesel_entry.posted', true)->assertJsonPath('data.diesel_entry.amount', '10434.00');
    }

    public function test_back_dated_entry_uses_the_rate_of_that_date_and_never_a_later_one(): void
    {
        $ctx = $this->seedOperationalFleet('BR');
        $this->travelTo(now()->addDays(10));
        $pump = $ctx['pump'];
        $this->asOwnerJson($ctx, 'POST', "/api/v1/fuel-pumps/{$pump->id}/rates", [
            'rate_per_litre' => '99.00', 'effective_at' => now()->subDay()->toIso8601String(),
        ])->assertCreated();
        $day = now('Asia/Kolkata')->subDays(5)->toDateString();

        $this->asOwnerJson($ctx, 'GET', "/api/v1/fuel-pumps/{$pump->id}/applicable-rate?date={$day}")
            ->assertOk()->assertJsonPath('data.rate.rate_per_litre', '90.00');
        $this->asDriverJson($ctx, 'GET', "/api/v1/fuel-pumps/{$pump->id}/applicable-rate?date={$day}")->assertOk();
        $this->asOwnerJson($ctx, 'POST', '/api/v1/diesel-entries', $this->diesel($ctx, ['filled_on' => $day]))
            ->assertCreated()
            ->assertJsonPath('data.diesel_entry.rate_per_litre', '90.00')
            ->assertJsonPath('data.diesel_entry.filled_on', $day);

        // Before the first rate on file there is none: a typed rate is accepted without a reason.
        $before = now('Asia/Kolkata')->subDays(30)->toDateString();
        $this->asOwnerJson($ctx, 'GET', "/api/v1/fuel-pumps/{$pump->id}/applicable-rate?date={$before}")
            ->assertOk()->assertJsonPath('data.rate', null);
        $this->asOwnerJson($ctx, 'POST', '/api/v1/diesel-entries', $this->diesel($ctx, [
            'filled_on' => $before, 'rate_per_litre' => '85.00', 'odometer_reading' => '1050.0', 'save_rate_to_pump' => true,
        ]))->assertCreated()->assertJsonPath('data.diesel_entry.rate_per_litre', '85.00');
        $this->assertSame(['85.00', '90.00', '99.00'], FuelPumpRate::query()->where('fuel_pump_id', $pump->id)
            ->orderBy('effective_at')->pluck('rate_per_litre')->map(fn ($r) => (string) $r)->all());
        $this->assertSame('99.00', (string) $pump->fresh()->current_diesel_rate);
    }

    public function test_driver_cannot_save_pump_rates_or_edit_a_checked_entry(): void
    {
        $ctx = $this->seedOperationalFleet('DL');
        $this->asDriverJson($ctx, 'POST', '/api/v1/driver/diesel-entries', $this->diesel($ctx, [
            'rate_per_litre' => '94.00', 'rate_override_reason' => 'Board rate', 'save_rate_to_pump' => true,
        ]))->assertForbidden();

        $id = $this->asDriverJson($ctx, 'POST', '/api/v1/driver/diesel-entries', $this->diesel($ctx))
            ->assertCreated()->json('data.diesel_entry.id');
        $this->asDriverJson($ctx, 'PATCH', "/api/v1/diesel-entries/{$id}", ['litres' => '95.000'])->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/diesel-entries/{$id}/verify")->assertOk();
        $this->asDriverJson($ctx, 'PATCH', "/api/v1/diesel-entries/{$id}", [
            'litres' => '96.000', 'correction_reason' => 'x',
        ])->assertStatus(422)->assertJsonPath('error.code', 'diesel_verified');
    }

    public function test_office_corrects_expenses_of_a_completed_unverified_trip(): void
    {
        $ctx = $this->seedOperationalFleet('CE');
        $trip = $this->tripFor($ctx);
        $id = $this->asDriverJson($ctx, 'POST', '/api/v1/driver/trip-expenses', [
            'trip_id' => $trip, 'expense_category_id' => $ctx['category']->id,
            'amount' => '500.00', 'expense_date' => now('Asia/Kolkata')->toDateString(),
        ])->assertCreated()->json('data.trip_expense.id');
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$trip}/complete", ['odometer_end' => '1400.0'])->assertOk();

        $this->asStaffJson($ctx, 'PATCH', "/api/v1/trip-expenses/{$id}", [
            'amount' => '650.00', 'correction_reason' => 'Receipt shows 650',
        ])->assertOk()->assertJsonPath('data.trip_expense.amount', '650.00')->assertJsonPath('data.trip_expense.locked', false);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trip-expenses/{$id}/approve")->assertOk();
        $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$trip}/contribution-preview")
            ->assertOk()->assertJsonPath('data.contribution_preview.actual_expense_amount', '650.00');
    }

    public function test_office_corrects_the_meter_reading_of_a_completed_trip_but_not_a_verified_one(): void
    {
        $ctx = $this->seedOperationalFleet('MC');
        $trip = $this->tripFor($ctx);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$trip}/complete", ['odometer_end' => '1900.0'])->assertOk();

        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/trips/{$trip}", ['odometer_end' => '1400.0'])->assertStatus(422);
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/trips/{$trip}", [
            'odometer_end' => '900.0', 'correction_reason' => 'x',
        ])->assertStatus(422);
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/trips/{$trip}", [
            'odometer_end' => '1400.0', 'correction_reason' => 'Typed 1900 by mistake',
        ])->assertOk()->assertJsonPath('data.trip.odometer_end', '1400.0');
        $this->assertSame('1400.0', (string) $ctx['vehicle']->fresh()->current_odometer);

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$trip}/verify")->assertOk();
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/trips/{$trip}", [
            'odometer_end' => '1500.0', 'correction_reason' => 'x',
        ])->assertStatus(422);
    }

    public function test_the_first_load_keeps_the_trip_places_and_a_bad_pay_type_is_refused(): void
    {
        $ctx = $this->seedOperationalFleet('PL');
        $from = $this->asOwnerJson($ctx, 'POST', '/api/v1/locations', ['name' => 'Rajkot'])->assertCreated()->json('data.location.id');
        $to = $this->asOwnerJson($ctx, 'POST', '/api/v1/locations', ['name' => 'Surat'])->assertCreated()->json('data.location.id');
        $trip = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'origin_location_id' => $from, 'destination_location_id' => $to, 'freight_amount' => '1000.00',
        ])->assertCreated()->json('data.trip.id');

        $this->assertDatabaseHas('trip_loads', [
            'trip_id' => $trip, 'origin_name_snapshot' => 'Rajkot', 'destination_name_snapshot' => 'Surat',
        ]);

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/drivers/{$ctx['driver']->id}/salary-history", [
            'compensation_type' => 'weekly', 'effective_from' => '2026-12-01',
        ])->assertStatus(422);
    }
}
