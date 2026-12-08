<?php

namespace Tests\Feature\Operations;

use App\Domain\Fuel\Models\DieselEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class DieselBillAmountTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_a_bill_amount_is_stored_exactly_and_survives_later_edits(): void
    {
        $ctx = $this->seedOperationalFleet('BILL');
        $base = [
            'vehicle_id' => $ctx['vehicle']->id, 'fuel_pump_id' => $ctx['pump']->id,
            'filled_on' => now()->toDateString(), 'payment_mode' => 'cash', 'rate_per_litre' => '92.50',
            'odometer_reading' => '1050.0',
        ];

        $id = $this->asOwnerJson($ctx, 'POST', '/api/v1/diesel-entries', $base + ['bill_amount' => '5001'])
            ->assertCreated()
            ->assertJsonPath('data.diesel_entry.amount', '5001.00')
            ->assertJsonPath('data.diesel_entry.litres', '54.065')
            ->assertJsonPath('data.diesel_entry.entry_basis', 'amount')
            ->json('data.diesel_entry.id');

        // A note, or the same figures sent back, never turns it into 5,001.01.
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/diesel-entries/$id", ['notes' => 'checked'])
            ->assertOk()->assertJsonPath('data.diesel_entry.amount', '5001.00');
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/diesel-entries/$id", ['litres' => '54.065', 'rate_per_litre' => '92.50'])
            ->assertOk()->assertJsonPath('data.diesel_entry.amount', '5001.00');

        // A different bill amount is kept exactly too; new litres go back to litres × rate.
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/diesel-entries/$id", ['bill_amount' => '3000'])
            ->assertOk()->assertJsonPath('data.diesel_entry.amount', '3000.00')->assertJsonPath('data.diesel_entry.litres', '32.432');
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/diesel-entries/$id", ['litres' => '10'])
            ->assertOk()->assertJsonPath('data.diesel_entry.amount', '925.00')->assertJsonPath('data.diesel_entry.entry_basis', 'litres');

        $this->asOwnerJson($ctx, 'POST', '/api/v1/diesel-entries', ['odometer_reading' => '1060.0', 'bill_amount' => '0'] + $base)->assertStatus(422);
        $this->asOwnerJson($ctx, 'POST', '/api/v1/diesel-entries', ['odometer_reading' => '1060.0'] + $base)->assertStatus(422);
        $this->assertSame(1, DieselEntry::query()->where('company_id', $ctx['company']->id)->count());
    }
}
