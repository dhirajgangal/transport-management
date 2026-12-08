<?php

namespace Tests\Feature\Operations;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/** UAT-016: owners see who did what, per company and per record. */
class CompanyActivityTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_owners_see_the_actor_and_changes_and_nobody_else_sees_anything(): void
    {
        $ctx = $this->seedOperationalFleet('ACT');
        $other = $this->seedOperationalFleet('OTH');
        $id = $this->asStaffJson($ctx, 'POST', '/api/v1/diesel-entries', [
            'vehicle_id' => $ctx['vehicle']->id, 'fuel_pump_id' => $ctx['pump']->id, 'filled_on' => now()->toDateString(),
            'litres' => '10', 'rate_per_litre' => '90', 'payment_mode' => 'cash', 'odometer_reading' => '1050.0',
        ])->assertCreated()->json('data.diesel_entry.id');
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/diesel-entries/$id", ['litres' => '12'])->assertOk();

        $history = $this->asOwnerJson($ctx, 'GET', "/api/v1/activity?subject=diesel_entry&subject_id=$id")->assertOk()->json('data.activity');
        $this->assertSame(['diesel.updated', 'diesel.created'], array_column($history, 'action'));
        $this->assertSame($ctx['owner']->name, $history[0]['actor']['name']);
        $this->assertSame($ctx['staff']->name, $history[1]['actor']['name']);
        $this->assertSame(['900.00', '1080.00'], $history[0]['details']['changes']['amount']);
        $this->assertStringNotContainsString('ip_address', json_encode($history));

        $this->assertGreaterThanOrEqual(2, $this->asOwnerJson($ctx, 'GET', '/api/v1/activity')->assertOk()->json('meta.total'));
        // Another company's owner finds nothing for the same record.
        $this->assertSame([], $this->asOwnerJson($other, 'GET', "/api/v1/activity?subject=diesel_entry&subject_id=$id")->assertOk()->json('data.activity'));
        $this->asStaffJson($ctx, 'GET', '/api/v1/activity')->assertForbidden();
        $this->asDriverJson($ctx, 'GET', '/api/v1/activity')->assertForbidden();

    }
}
