<?php

namespace Tests\Feature\Operations;

use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Trips\Enums\TripStatus;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripLoad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class TripLoadsAndAdvancesTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_legacy_trip_create_backfills_single_load_and_sums_freight(): void
    {
        $ctx = $this->seedOperationalFleet('LL');

        $trip = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'party_id' => $ctx['party']->id,
            'freight_amount' => '4500.00',
        ])->assertCreated()->json('data.trip');

        $this->assertDatabaseCount('trip_loads', 1);
        $this->assertSame('4500.00', $trip['freight_amount']);

        $load = TripLoad::query()->first();
        $this->assertTrue((bool) $load->is_legacy_single_load);
    }

    public function test_multi_load_updates_trip_freight_sum(): void
    {
        $ctx = $this->seedOperationalFleet('LM');

        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'party_id' => $ctx['party']->id,
            'freight_amount' => '1000.00',
        ])->assertCreated()->json('data.trip.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/loads", [
            'freight_basis' => 'fixed',
            'freight_amount' => '2500.00',
            'party_id' => $ctx['party']->id,
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}")
            ->assertOk()
            ->assertJsonPath('data.trip.freight_amount', '3500.00')
            ->assertJsonCount(2, 'data.loads');
    }

    public function test_freight_quote_quantity_rate(): void
    {
        $ctx = $this->seedOperationalFleet('FQ');

        $this->asOwnerJson($ctx, 'POST', '/api/v1/freight/quote', [
            'freight_basis' => 'quantity_rate',
            'quantity' => '12.500',
            'rate' => '80.0000',
        ])
            ->assertOk()
            ->assertJsonPath('data.quote.freight_amount', '1000.00')
            ->assertJsonPath('data.quote.formula', 'quantity × rate');
    }

    public function test_driver_advance_excluded_from_contribution_and_profit(): void
    {
        $ctx = $this->seedOperationalFleet('AD');

        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '10000.00',
        ])->assertCreated()->json('data.trip.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/advances", [
            'amount' => '10000.00',
            'advance_date' => now()->toDateString(),
            'advance_kind' => 'initial',
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/trip-expenses', [
            'trip_id' => $tripId,
            'expense_category_id' => $ctx['category']->id,
            'amount' => '6000.00',
            'expense_date' => now()->toDateString(),
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}/profit-preview")
            ->assertOk()
            ->assertJsonPath('data.profit_preview.expense_amount', '6000.00')
            ->assertJsonPath('data.profit_preview.driver_advance_amount', '10000.00')
            ->assertJsonPath('data.profit_preview.profit_amount', '4000.00');

        $settlement = $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}/advance-settlement")
            ->assertOk()
            ->json('data.advance_settlement');

        $this->assertSame('10000.00', $settlement['total_advance_amount']);
        $this->assertSame('6000.00', $settlement['total_actual_expense_amount']);
        $this->assertSame('6000.00', $settlement['utilized_amount']);
        $this->assertSame('0.00', $settlement['reimbursement_payable_amount']);
        $this->assertSame('4000.00', $settlement['outstanding_amount']);

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/advance-returns", [
            'amount' => '4000.00',
            'event_date' => now()->toDateString(),
        ])->assertOk()->assertJsonPath('data.advance_settlement.outstanding_amount', '0.00');

        $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}/contribution-preview")
            ->assertOk()
            ->assertJsonPath('data.contribution_preview.contribution_amount', '4000.00')
            ->assertJsonPath('data.contribution_preview.advance_excluded_from_contribution', true);
    }

    public function test_trip_stops_crud(): void
    {
        $ctx = $this->seedOperationalFleet('ST');

        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'freight_amount' => '100.00',
        ])->assertCreated()->json('data.trip.id');

        $stopId = $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/stops", [
            'stop_type' => 'load',
            'location_name_snapshot' => 'Ahmedabad',
        ])->assertCreated()->json('data.stop.id');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/stops", [
            'stop_type' => 'unload',
            'location_name_snapshot' => 'Surat',
        ])->assertCreated();

        $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$tripId}/stops")
            ->assertOk()
            ->assertJsonCount(2, 'data.stops');

        $this->asOwnerJson($ctx, 'DELETE', "/api/v1/trips/{$tripId}/stops/{$stopId}")
            ->assertOk();
    }

    public function test_driver_records_stop_progress_and_evidence_only_on_own_active_trip(): void
    {
        Storage::fake('local');
        $ctx = $this->seedOperationalFleet('SP');
        $tripId = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', ['freight_amount' => '100.00'])->assertCreated()->json('data.trip.id');
        $stopId = $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$tripId}/stops", ['stop_type' => 'unload', 'location_name_snapshot' => 'Rajkot'])->assertCreated()->json('data.stop.id');
        $base = "/api/v1/trips/{$tripId}/stops";
        $trip = Trip::query()->withoutGlobalScopes()->findOrFail($tripId);

        // Not their trip.
        $this->asDriverJson($ctx, 'POST', "{$base}/{$stopId}/progress", ['action' => 'arrive'])->assertForbidden();
        $trip->forceFill(['driver_id' => $ctx['driver']->id, 'status' => TripStatus::Assigned])->saveQuietly();
        $this->asDriverJson($ctx, 'POST', "{$base}/{$stopId}/progress", ['action' => 'arrive'])->assertStatus(422)->assertJsonPath('error.code', 'trip_not_active');

        $trip->forceFill(['status' => TripStatus::InProgress])->saveQuietly();
        $this->asDriverJson($ctx, 'POST', "{$base}/{$stopId}/progress", ['action' => 'complete'])->assertStatus(422)->assertJsonPath('error.code', 'stop_not_arrived');
        $arrived = $this->asDriverJson($ctx, 'POST', "{$base}/{$stopId}/progress", ['action' => 'arrive', 'location_name_snapshot' => 'Changed', 'arrived_at' => '2000-01-01'])->assertOk()->json('data.stop');
        $this->assertSame('Rajkot', $arrived['location_name_snapshot']);
        $this->assertStringStartsNotWith('2000', $arrived['arrived_at']);
        $this->travel(5)->minutes();
        $again = $this->asDriverJson($ctx, 'POST', "{$base}/{$stopId}/progress", ['action' => 'arrive'])->assertOk()->json('data.stop.arrived_at');
        $this->assertSame($arrived['arrived_at'], $again);
        $this->assertNotNull($this->asDriverJson($ctx, 'POST', "{$base}/{$stopId}/progress", ['action' => 'complete'])->assertOk()->json('data.stop.departed_at'));

        $this->actingAsMobile($ctx['driverUser'], $ctx['company'], TenantRole::Driver);
        $this->post("{$base}/{$stopId}/evidence", ['file' => UploadedFile::fake()->image('pod.jpg')], ['Accept' => 'application/json'])->assertCreated();
        $listed = $this->asDriverJson($ctx, 'GET', $base)->assertOk();
        $listed->assertJsonPath('data.can_record_progress', true);
        $evidenceId = $listed->json('data.stops.0.evidence.0.id');
        $this->actingAsMobile($ctx['driverUser'], $ctx['company'], TenantRole::Driver);
        $this->get("{$base}/{$stopId}/evidence/{$evidenceId}")->assertOk();

        // Commercial and route changes stay with the office.
        $this->asDriverJson($ctx, 'PATCH', "{$base}/{$stopId}", ['address' => 'x'])->assertForbidden();
        $this->asDriverJson($ctx, 'DELETE', "{$base}/{$stopId}")->assertForbidden();
        $this->asDriverJson($ctx, 'POST', $base, ['stop_type' => 'load'])->assertForbidden();

        $trip->forceFill(['status' => TripStatus::Completed])->saveQuietly();
        $this->asDriverJson($ctx, 'GET', $base)->assertJsonPath('data.can_record_progress', false);
        $this->actingAsMobile($ctx['driverUser'], $ctx['company'], TenantRole::Driver);
        $this->post("{$base}/{$stopId}/evidence", ['file' => UploadedFile::fake()->image('late.jpg')], ['Accept' => 'application/json'])->assertStatus(422);
    }
}
