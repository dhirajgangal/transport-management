<?php

namespace Tests\Feature\Operations;

use App\Domain\Trips\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class IdempotencyTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_idempotency_key_replays_same_create_response(): void
    {
        $ctx = $this->seedOperationalFleet('ID');
        $headers = ['Idempotency-Key' => 'trip-create-001'];

        $first = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'freight_amount' => '2500.00',
            'planned_start_date' => now()->toDateString(),
        ], $headers)
            ->assertCreated()
            ->json();

        $second = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'freight_amount' => '2500.00',
            'planned_start_date' => now()->toDateString(),
        ], $headers)
            ->assertCreated()
            ->json();

        $this->assertSame($first['data']['trip']['id'], $second['data']['trip']['id']);
        $this->assertSame(1, Trip::query()->count());
    }

    public function test_idempotency_key_conflict_on_different_payload(): void
    {
        $ctx = $this->seedOperationalFleet('IC');
        $headers = ['Idempotency-Key' => 'trip-create-conflict'];

        $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', ['freight_amount' => '100.00'], $headers)
            ->assertCreated();

        $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', ['freight_amount' => '200.00'], $headers)
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'idempotency_conflict');
    }
}
