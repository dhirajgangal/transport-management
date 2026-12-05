<?php

namespace Tests\Feature\Sync;

use App\Domain\SaaS\Services\FeatureCatalogService;
use App\Domain\Tenancy\Enums\TenantRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class Phase6OfflineGapsTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_offline_trip_and_load_apply_once_and_an_unused_receipt_can_be_discarded(): void
    {
        app(FeatureCatalogService::class)->seedDefaults();
        $ctx = $this->seedOperationalFleet('GAPS');
        $device = (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/sync/devices', ['device_uuid' => (string) Str::uuid(), 'platform' => 'android'])->json('data.device.id');
        $trip = (string) Str::uuid();
        $load = (string) Str::uuid();
        $tripOp = (string) Str::uuid();
        $body = ['sync_device_id' => $device, 'operations' => [
            ['operation_uuid' => $tripOp, 'operation_type' => 'trip.create', 'client_entity_uuid' => $trip, 'payload' => ['planned_start_date' => '2026-12-04']],
            ['operation_uuid' => (string) Str::uuid(), 'operation_type' => 'trip_load.create', 'client_entity_uuid' => $load, 'depends_on_operation_uuid' => $tripOp,
                'payload' => ['trip_client_entity_uuid' => $trip, 'origin_name_snapshot' => 'A', 'destination_name_snapshot' => 'B']],
        ]];
        foreach ([1, 2] as $_) {
            $this->asOwnerJson($ctx, 'POST', '/api/v1/sync/push', $body)->assertOk()
                ->assertJsonPath('data.results.0.status', 'applied')->assertJsonPath('data.results.1.status', 'applied');
        }
        $this->assertDatabaseCount('trip_loads', 1);

        $this->actingAsMobile($ctx['owner'], $ctx['company'], TenantRole::Owner);
        $receipt = (string) Str::uuid();
        $headers = ['Accept' => 'application/json', 'X-Company-Id' => (string) $ctx['company']->id];
        $this->withHeaders($headers)->post('/api/v1/sync/attachments', ['file' => UploadedFile::fake()->image('r.jpg'), 'client_attachment_uuid' => $receipt, 'sync_device_id' => $device])->assertSuccessful();
        // Another user cannot remove it.
        $this->asDriverJson($ctx, 'DELETE', "/api/v1/sync/attachments/{$receipt}")->assertOk()->assertJsonPath('data.removed', false);
        $this->asOwnerJson($ctx, 'DELETE', "/api/v1/sync/attachments/{$receipt}")->assertOk()->assertJsonPath('data.removed', true);
        $this->asOwnerJson($ctx, 'DELETE', "/api/v1/sync/attachments/{$receipt}")->assertOk()->assertJsonPath('data.removed', false);
    }
}
