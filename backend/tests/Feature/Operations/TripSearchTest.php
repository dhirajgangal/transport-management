<?php

namespace Tests\Feature\Operations;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class TripSearchTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_search_matches_number_and_stays_inside_the_company(): void
    {
        $ctx = $this->seedOperationalFleet('TS');

        $trip = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id,
            'driver_id' => $ctx['driver']->id,
            'freight_amount' => '100.00',
        ])->assertCreated()->json('data.trip');

        $this->asOwnerJson($ctx, 'GET', '/api/v1/trips?search='.urlencode($trip['trip_number']))
            ->assertOk()->assertJsonCount(1, 'data.trips');
        // Wildcards are literal text, so they cannot be used to match everything.
        $this->asOwnerJson($ctx, 'GET', '/api/v1/trips?search='.urlencode('%'))
            ->assertOk()->assertJsonCount(0, 'data.trips');

        $other = $this->seedOperationalFleet('TT');
        $this->asOwnerJson($other, 'GET', '/api/v1/trips?search='.urlencode($ctx['vehicle']->registration_number))
            ->assertOk()->assertJsonCount(0, 'data.trips');
    }
}
