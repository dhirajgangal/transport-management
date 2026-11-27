<?php

namespace Tests\Feature\Operations;

use App\Domain\Fleet\Models\Location;
use App\Domain\Shared\Support\Money;
use App\Domain\Trips\Enums\TripStatus;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripLoad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * Confirmed client round-trip rule (ADR-034).
 * Amreli → Ankleshwar → Ahmedabad → Deesa → Amreli = ONE parent trip, four freight entries.
 * Amounts are illustrative fixtures only — not customer financial records.
 */
class RoundTripClientRequirementTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_amreli_round_trip_four_freights_shared_expenses_once(): void
    {
        $ctx = $this->seedOperationalFleet('RT');

        $locations = [
            'Amreli' => Location::factory()->create(['company_id' => $ctx['company']->id, 'name' => 'Amreli']),
            'Ankleshwar' => Location::factory()->create(['company_id' => $ctx['company']->id, 'name' => 'Ankleshwar']),
            'Ahmedabad' => Location::factory()->create(['company_id' => $ctx['company']->id, 'name' => 'Ahmedabad']),
            'Deesa' => Location::factory()->create(['company_id' => $ctx['company']->id, 'name' => 'Deesa']),
        ];

        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'origin_location_id' => $locations['Amreli']->id,
            'destination_location_id' => $locations['Amreli']->id,
            'planned_start_date' => now()->toDateString(),
            'freight_amount' => '0.00',
        ])->assertCreated()->json('data.trip.id');

        // Replace legacy backfill load with the four client freight movements.
        TripLoad::query()->where('trip_id', $tripId)->delete();

        $segments = [
            ['Amreli', 'Ankleshwar', '15000.00'],
            ['Ankleshwar', 'Ahmedabad', '8000.00'],
            ['Ahmedabad', 'Deesa', '12000.00'],
            ['Deesa', 'Amreli', '18000.00'],
        ];

        foreach ($segments as $index => [$from, $to, $freight]) {
            $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/loads", [
                'sequence' => $index + 1,
                'origin_location_id' => $locations[$from]->id,
                'destination_location_id' => $locations[$to]->id,
                'party_id' => $ctx['party']->id,
                'freight_basis' => 'fixed',
                'freight_amount' => $freight,
            ])->assertCreated();
        }

        $this->assertSame(1, Trip::query()->count());
        $this->assertSame(4, TripLoad::query()->where('trip_id', $tripId)->count());

        // Shared actual expenses totaling 28,200 — multiple rows, counted once.
        foreach (['10000.00', '8000.00', '5200.00', '5000.00'] as $amount) {
            $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', [
                'trip_id' => $tripId,
                'expense_category_id' => $ctx['category']->id,
                'amount' => $amount,
                'expense_date' => now()->toDateString(),
                'client_uuid' => (string) Str::uuid(),
            ])->assertCreated();
        }

        $preview = $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}/contribution-preview")
            ->assertOk()
            ->json('data.contribution_preview');

        $this->assertSame(4, $preview['freight_entry_count']);
        $this->assertSame('53000.00', $preview['freight_amount']);
        $this->assertSame('28200.00', $preview['actual_expense_amount']);
        $this->assertSame('24800.00', $preview['contribution_amount']);
        $this->assertTrue($preview['profitability_complete']);
        $this->assertTrue($preview['shared_expenses_counted_once']);

        $report = $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}/round-trip-report")
            ->assertOk()
            ->json('data.round_trip_report');

        $this->assertSame('round_trip_grouped', $report['report_type']);
        $this->assertCount(4, $report['freight_movements']);
        $this->assertSame('53000.00', $report['totals']['total_freight_amount']);
        $this->assertSame('28200.00', $report['totals']['actual_expense_amount']);
        $this->assertSame('24800.00', $report['totals']['contribution_amount']);
        $this->assertTrue($report['totals']['shared_expenses_counted_once']);
        $this->assertSame('Amreli', $report['freight_movements'][0]['origin']);
        $this->assertSame('Ankleshwar', $report['freight_movements'][0]['destination']);
        $this->assertSame('15000.00', $report['freight_movements'][0]['freight_amount']);
    }

    public function test_completing_one_freight_does_not_complete_parent_round_trip(): void
    {
        $ctx = $this->seedOperationalFleet('RL');

        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '1000.00',
        ])->assertCreated()->json('data.trip.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/assign", [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
        ])->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/start", [
            'odometer_start' => '1000.0',
        ])->assertOk();

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/loads", [
            'freight_basis' => 'fixed',
            'freight_amount' => '2000.00',
            'party_id' => $ctx['party']->id,
            'origin_name_snapshot' => 'Ankleshwar',
            'destination_name_snapshot' => 'Ahmedabad',
        ])->assertCreated();

        $this->assertSame(TripStatus::InProgress, Trip::query()->findOrFail($tripId)->status);
        $this->assertSame(2, TripLoad::query()->where('trip_id', $tripId)->count());
    }

    public function test_missing_freight_marks_profitability_incomplete(): void
    {
        $ctx = $this->seedOperationalFleet('MF');

        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '10000.00',
        ])->assertCreated()->json('data.trip.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/loads", [
            'party_id' => $ctx['party']->id,
            'origin_name_snapshot' => 'Ahmedabad',
            'destination_name_snapshot' => 'Deesa',
            // freight omitted → missing
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', [
            'trip_id' => $tripId,
            'expense_category_id' => $ctx['category']->id,
            'amount' => '1000.00',
            'expense_date' => now()->toDateString(),
        ])->assertCreated();

        $preview = $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}/contribution-preview")
            ->assertOk()
            ->json('data.contribution_preview');

        $this->assertSame(1, $preview['missing_freight_count']);
        $this->assertFalse($preview['profitability_complete']);
        $this->assertSame('10000.00', $preview['known_freight_subtotal']);
    }

    public function test_empty_travel_segment_does_not_invent_freight(): void
    {
        $ctx = $this->seedOperationalFleet('ET');

        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '5000.00',
        ])->assertCreated()->json('data.trip.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/loads", [
            'is_empty_travel' => true,
            'origin_name_snapshot' => 'Deesa',
            'destination_name_snapshot' => 'Amreli',
            'freight_amount' => '9999.00', // must be ignored / forced to zero
        ])->assertCreated();

        $trip = $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}")
            ->assertOk()
            ->json('data.trip');

        $this->assertSame('5000.00', $trip['freight_amount']);

        $empty = TripLoad::query()->where('trip_id', $tripId)->where('is_empty_travel', true)->first();
        $this->assertNotNull($empty);
        $this->assertSame('0.00', Money::toApiString($empty->freight_amount));
    }

    public function test_expense_optional_load_ref_still_counted_once(): void
    {
        $ctx = $this->seedOperationalFleet('EL');

        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '20000.00',
        ])->assertCreated()->json('data.trip.id');

        $loadId = TripLoad::query()->where('trip_id', $tripId)->value('id');

        $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', [
            'trip_id' => $tripId,
            'trip_load_id' => $loadId,
            'expense_category_id' => $ctx['category']->id,
            'amount' => '3000.00',
            'expense_date' => now()->toDateString(),
        ])->assertCreated()->assertJsonPath('data.trip_expense.trip_load_id', $loadId);

        $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}/contribution-preview")
            ->assertOk()
            ->assertJsonPath('data.contribution_preview.actual_expense_amount', '3000.00')
            ->assertJsonPath('data.contribution_preview.contribution_amount', '17000.00');
    }

    public function test_idempotent_expense_replay_and_cross_company_deny(): void
    {
        $ctx = $this->seedOperationalFleet('ID');
        $other = $this->seedOperationalFleet('OX');

        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '1000.00',
        ])->assertCreated()->json('data.trip.id');

        $key = (string) Str::uuid();
        $payload = [
            'trip_id' => $tripId,
            'expense_category_id' => $ctx['category']->id,
            'amount' => '500.00',
            'expense_date' => now()->toDateString(),
            'client_uuid' => (string) Str::uuid(),
        ];

        $first = $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', $payload, [
            'Idempotency-Key' => $key,
        ])->assertCreated();

        $second = $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', $payload, [
            'Idempotency-Key' => $key,
        ])->assertCreated();

        $this->assertSame($first->json('data.trip_expense.id'), $second->json('data.trip_expense.id'));
        $this->assertDatabaseCount('trip_expenses', 1);

        $this->asOwnerJson($other, 'GET', "/api/v1/trips/{$tripId}")
            ->assertNotFound();
    }
}
