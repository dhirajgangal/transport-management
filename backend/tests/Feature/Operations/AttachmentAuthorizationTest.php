<?php

namespace Tests\Feature\Operations;

use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\DriverVehicleAssignment;
use App\Domain\Fleet\Models\VehicleExpense;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Shared\Models\Attachment;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripExpense;
use App\Domain\Trips\Models\TripStop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class AttachmentAuthorizationTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_driver_attaches_only_to_own_records(): void
    {
        Storage::fake('local');
        $ctx = $this->seedOperationalFleet('ATD');
        $mine = $this->records($ctx, $ctx['driver'], $ctx['driverUser']->id);
        $theirs = $this->records($ctx, Driver::factory()->create(['company_id' => $ctx['company']->id]), $ctx['owner']->id);
        $foreign = $this->seedOperationalFleet('ATX');
        $foreignRecords = $this->records($foreign, $foreign['driver'], $foreign['driverUser']->id);

        foreach (['trip', 'diesel_entry', 'trip_expense'] as $type) {
            $this->upload($ctx, 'driverUser', TenantRole::Driver, $type, $mine[$type])->assertCreated();
            $this->upload($ctx, 'driverUser', TenantRole::Driver, $type, $theirs[$type])->assertForbidden();
            $this->upload($ctx, 'driverUser', TenantRole::Driver, $type, $foreignRecords[$type])->assertNotFound();
        }
        foreach ([$mine, $theirs] as $set) {
            $this->upload($ctx, 'driverUser', TenantRole::Driver, 'vehicle_expense', $set['vehicle_expense'])->assertForbidden();
        }
        $this->upload($ctx, 'driverUser', TenantRole::Driver, 'vehicle_expense', $foreignRecords['vehicle_expense'])->assertNotFound();

        // The mobile app uploads a receipt before its entry exists.
        $this->upload($ctx, 'driverUser', TenantRole::Driver, 'diesel_entry', null)->assertCreated();
        $this->assertSame(4, $this->attachmentCount($ctx));
    }

    public function test_driver_history_is_read_only_after_assignment_ends(): void
    {
        Storage::fake('local');
        $ctx = $this->seedOperationalFleet('ATH');
        $mine = $this->records($ctx, $ctx['driver'], $ctx['driverUser']->id);
        DriverVehicleAssignment::query()->where('driver_id', $ctx['driver']->id)->update(['assigned_to' => now()->addSecond()]);

        foreach (['diesel_entry', 'trip_expense'] as $type) {
            $this->upload($ctx, 'driverUser', TenantRole::Driver, $type, $mine[$type])->assertForbidden();
        }
    }

    public function test_owner_and_office_staff_attach_within_their_company_only(): void
    {
        Storage::fake('local');
        $ctx = $this->seedOperationalFleet('ATO');
        $own = $this->records($ctx, $ctx['driver'], $ctx['driverUser']->id);
        $foreign = $this->seedOperationalFleet('ATY');
        $foreignRecords = $this->records($foreign, $foreign['driver'], $foreign['driverUser']->id);

        foreach (['owner' => TenantRole::Owner, 'staff' => TenantRole::OfficeStaff] as $who => $role) {
            foreach ($own as $type => $id) {
                $this->upload($ctx, $who, $role, $type, $id)->assertCreated();
                $this->upload($ctx, $who, $role, $type, $foreignRecords[$type])->assertNotFound();
                $this->upload($ctx, $who, $role, $type, 999999)->assertNotFound();
            }
        }
        $this->assertSame(8, $this->attachmentCount($ctx));
    }

    public function test_sync_upload_cannot_plant_evidence_on_another_drivers_stop(): void
    {
        Storage::fake('local');
        $ctx = $this->seedOperationalFleet('ATS');
        $other = Driver::factory()->create(['company_id' => $ctx['company']->id]);
        $theirs = $this->records($ctx, $other, $ctx['owner']->id);
        app(TenantContext::class)->set($ctx['company']->id);
        $stop = TripStop::query()->create([
            'company_id' => $ctx['company']->id, 'trip_id' => $theirs['trip'], 'sequence' => 1, 'stop_type' => 'unload',
        ]);
        $device = (int) $this->asDriverJson($ctx, 'POST', '/api/v1/sync/devices', ['device_uuid' => (string) Str::uuid(), 'platform' => 'android'])
            ->assertSuccessful()->json('data.device.id');

        $this->syncUpload($ctx, $device, TripStop::class, $stop->id)->assertStatus(422);
        $this->syncUpload($ctx, $device, 'trip', $theirs['trip'])->assertForbidden();
        $this->syncUpload($ctx, $device, 'trip_expense', $theirs['trip_expense'])->assertForbidden();
        $this->assertSame(0, $this->attachmentCount($ctx));

        $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$theirs['trip']}/stops")->assertOk()
            ->assertJsonCount(0, 'data.stops.0.evidence');
    }

    /** @return array{trip: int, diesel_entry: int, trip_expense: int, vehicle_expense: int} */
    private function records(array $ctx, Driver $driver, int $creatorId): array
    {
        app(TenantContext::class)->set($ctx['company']->id);
        $base = ['company_id' => $ctx['company']->id, 'vehicle_id' => $ctx['vehicle']->id];
        $trip = Trip::factory()->create($base + ['driver_id' => $driver->id]);
        $diesel = DieselEntry::factory()->create($base + [
            'driver_id' => $driver->id, 'trip_id' => $trip->id, 'fuel_pump_id' => $ctx['pump']->id, 'filled_at' => now(),
        ]);
        $expense = TripExpense::factory()->create([
            'company_id' => $ctx['company']->id, 'trip_id' => $trip->id,
            'expense_category_id' => $ctx['category']->id, 'created_by' => $creatorId,
        ]);
        $vehicleExpense = VehicleExpense::query()->create($base + [
            'expense_category_id' => $ctx['category']->id, 'amount' => '10.00', 'expense_date' => now()->toDateString(),
        ]);

        return ['trip' => $trip->id, 'diesel_entry' => $diesel->id, 'trip_expense' => $expense->id, 'vehicle_expense' => $vehicleExpense->id];
    }

    private function upload(array $ctx, string $who, TenantRole $role, string $type, ?int $id): TestResponse
    {
        $this->actingAsMobile($ctx[$who], $ctx['company'], $role);

        return $this->withHeaders(['X-Company-Id' => (string) $ctx['company']->id, 'Accept' => 'application/json'])
            ->post('/api/v1/attachments', array_filter([
                'file' => UploadedFile::fake()->image('r.jpg'),
                'attachable_type' => $type,
                'attachable_id' => $id,
            ]));
    }

    private function syncUpload(array $ctx, int $device, string $type, int $id): TestResponse
    {
        $this->actingAsMobile($ctx['driverUser'], $ctx['company'], TenantRole::Driver);

        return $this->withHeaders(['X-Company-Id' => (string) $ctx['company']->id, 'Accept' => 'application/json'])
            ->post('/api/v1/sync/attachments', [
                'file' => UploadedFile::fake()->image('r.jpg', random_int(10, 500), 10),
                'client_attachment_uuid' => (string) Str::uuid(),
                'sync_device_id' => $device,
                'parent_entity_type' => $type,
                'parent_server_entity_id' => $id,
            ]);
    }

    private function attachmentCount(array $ctx): int
    {
        return Attachment::query()->withoutGlobalScope('company')->where('company_id', $ctx['company']->id)->count();
    }
}
