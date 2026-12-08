<?php

namespace Tests\Feature\Operations;

use App\Domain\Accounting\Services\ChartOfAccountsSeeder;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Fuel\Models\FuelPump;
use App\Domain\Fuel\Models\FuelPumpRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/** Client UAT-013: a pump needs no diesel rate; the rate is the one on each bill, and the last one paid is suggested. */
class PumpWithoutRateDieselTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    /** @param  array<string, mixed>  $ctx */
    private function fill(array $ctx, int $pump, string $date, string $rate, string $odometer, array $extra = []): array
    {
        return array_merge([
            'vehicle_id' => $ctx['vehicle']->id, 'fuel_pump_id' => $pump, 'litres' => '50.000', 'rate_per_litre' => $rate,
            'odometer_reading' => $odometer, 'payment_mode' => 'credit', 'filled_on' => $date,
        ], $extra);
    }

    public function test_a_pump_without_rate_takes_the_bill_rate_and_suggests_the_last_one_paid(): void
    {
        $ctx = $this->seedOperationalFleet('PWR');
        app(ChartOfAccountsSeeder::class)->seedForCompany($ctx['company']->id);
        $first = now()->subDays(3)->toDateString();
        $second = now()->subDay()->toDateString();

        // 1. A pump is created with name, city and mobile only.
        $pump = (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/fuel-pumps', ['name' => 'Bill Rate Pump', 'city' => 'Surat', 'mobile' => '9876500011'])
            ->assertCreated()->json('data.fuel_pump.id');
        $this->assertNull(FuelPump::query()->findOrFail($pump)->current_diesel_rate);
        $this->assertSame(0, FuelPumpRate::query()->where('fuel_pump_id', $pump)->count());
        $this->asOwnerJson($ctx, 'GET', "/api/v1/fuel-pumps/{$pump}/applicable-rate?date={$first}")->assertOk()
            ->assertJsonPath('data.rate', null)->assertJsonPath('data.last_paid', null);

        // Without a rate on the bill there is nothing to price it with.
        $this->asStaffJson($ctx, 'POST', '/api/v1/diesel-entries', $this->fill($ctx, $pump, $first, '', '1100.0'))
            ->assertStatus(422)->assertJsonPath('error.code', 'rate_missing');

        // 2. The first purchase at Rs 94, with no reason asked: no rate is being overridden.
        $one = (int) $this->asStaffJson($ctx, 'POST', '/api/v1/diesel-entries', $this->fill($ctx, $pump, $first, '94', '1100.0'))
            ->assertCreated()->assertJsonPath('data.diesel_entry.amount', '4700.00')->json('data.diesel_entry.id');
        $this->assertSame(0, FuelPumpRate::query()->where('fuel_pump_id', $pump)->count(), 'A bill rate is not pump rate history.');

        // 3. The next entry is offered Rs 94 as the last rate paid, not as the pump rate.
        $this->asStaffJson($ctx, 'GET', "/api/v1/fuel-pumps/{$pump}/applicable-rate?date={$second}")->assertOk()
            ->assertJsonPath('data.rate', null)
            ->assertJsonPath('data.last_paid.rate_per_litre', '94.00')
            ->assertJsonPath('data.last_paid.filled_on', $first);

        // 4. The next purchase at Rs 94.50.
        $this->asStaffJson($ctx, 'POST', '/api/v1/diesel-entries', $this->fill($ctx, $pump, $second, '94.50', '1200.0'))
            ->assertCreated()->assertJsonPath('data.diesel_entry.amount', '4725.00');

        // 5. The first purchase keeps Rs 94.
        $this->assertSame('94.00', (string) DieselEntry::query()->findOrFail($one)->rate_per_litre);
        $this->assertSame('4700.00', (string) DieselEntry::query()->findOrFail($one)->amount);

        // 6. A back-dated entry is offered the rate paid on or before its date, never a later one.
        $this->asStaffJson($ctx, 'GET', "/api/v1/fuel-pumps/{$pump}/applicable-rate?date={$first}")->assertOk()
            ->assertJsonPath('data.last_paid.rate_per_litre', '94.00');
        $this->asStaffJson($ctx, 'GET', '/api/v1/fuel-pumps/'.$pump.'/applicable-rate?date='.now()->subDays(5)->toDateString())->assertOk()
            ->assertJsonPath('data.last_paid', null);
        $this->asStaffJson($ctx, 'GET', '/api/v1/fuel-pumps/'.$pump.'/applicable-rate?date='.now()->toDateString())->assertOk()
            ->assertJsonPath('data.last_paid.rate_per_litre', '94.50');

        // 9. The pump ledger and posting use each bill's own rate.
        $this->asOwnerJson($ctx, 'POST', "/api/v1/diesel-entries/{$one}/verify")->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/diesel-entries/{$one}/post")->assertSuccessful();
        $ledger = json_encode($this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/fuel-pumps/{$pump}/ledger")->assertOk()->json('data'));
        $this->assertStringContainsString('4700.00', (string) $ledger);
    }

    public function test_driver_bills_do_not_become_pump_rates_or_unverified_suggestions(): void
    {
        $ctx = $this->seedOperationalFleet('PWD');
        $today = now()->toDateString();
        $pump = (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/fuel-pumps', ['name' => 'Driver Pump'])->assertCreated()->json('data.fuel_pump.id');

        // 7. A driver records the bill rate, but cannot add it to the pump's rates.
        $this->asDriverJson($ctx, 'POST', '/api/v1/driver/diesel-entries', $this->fill($ctx, $pump, $today, '96', '1100.0', ['save_rate_to_pump' => true]))
            ->assertForbidden();
        $driverEntry = (int) $this->asDriverJson($ctx, 'POST', '/api/v1/driver/diesel-entries', $this->fill($ctx, $pump, $today, '96', '1100.0'))
            ->assertCreated()->assertJsonPath('data.diesel_entry.amount', '4800.00')->json('data.diesel_entry.id');
        $this->assertSame(0, FuelPumpRate::query()->where('fuel_pump_id', $pump)->count());

        // An unverified driver bill is not offered to others; once verified it is.
        $this->asStaffJson($ctx, 'GET', "/api/v1/fuel-pumps/{$pump}/applicable-rate?date={$today}")->assertOk()->assertJsonPath('data.last_paid', null);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/diesel-entries/{$driverEntry}/verify")->assertOk();
        $this->asStaffJson($ctx, 'GET', "/api/v1/fuel-pumps/{$pump}/applicable-rate?date={$today}")->assertOk()
            ->assertJsonPath('data.last_paid.rate_per_litre', '96.00');

        // The owner may save a bill rate to the pump; it then answers as the pump rate.
        $this->asOwnerJson($ctx, 'POST', '/api/v1/diesel-entries', $this->fill($ctx, $pump, $today, '95', '1200.0', ['save_rate_to_pump' => true]))
            ->assertCreated();
        $this->asStaffJson($ctx, 'GET', "/api/v1/fuel-pumps/{$pump}/applicable-rate?date={$today}")->assertOk()
            ->assertJsonPath('data.rate.rate_per_litre', '95.00')->assertJsonPath('data.last_paid', null);
        $this->assertSame('96.00', (string) DieselEntry::query()->findOrFail($driverEntry)->rate_per_litre);
    }

    public function test_an_offline_fill_at_a_pump_without_rate_syncs_with_its_bill_rate_once(): void
    {
        $ctx = $this->seedOperationalFleet('PWO');
        $pump = (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/fuel-pumps', ['name' => 'Offline Pump'])->assertCreated()->json('data.fuel_pump.id');
        $device = (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/sync/devices', ['device_uuid' => (string) Str::uuid(), 'platform' => 'android'])
            ->json('data.device.id');

        // 8. The rate typed on the phone travels with the entry; a retry adds nothing.
        $operation = [
            'operation_uuid' => (string) Str::uuid(), 'operation_type' => 'diesel.create', 'client_entity_uuid' => (string) Str::uuid(),
            'payload' => $this->fill($ctx, $pump, now()->toDateString(), '94', '1100.0', ['payment_mode' => 'cash']),
        ];
        foreach ([1, 2] as $_) {
            $this->asOwnerJson($ctx, 'POST', '/api/v1/sync/push', ['sync_device_id' => $device, 'operations' => [$operation]])
                ->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        }
        $entries = DieselEntry::query()->where('fuel_pump_id', $pump)->get();
        $this->assertCount(1, $entries);
        $this->assertSame('4700.00', (string) $entries->first()?->amount);
        $this->assertSame(0, FuelPumpRate::query()->where('fuel_pump_id', $pump)->count());
    }

    public function test_a_bill_rate_different_from_the_owner_pump_rate_needs_no_reason(): void
    {
        $ctx = $this->seedOperationalFleet('PWN');
        $pump = (int) $ctx['pump']->id;
        $rates = FuelPumpRate::query()->where('fuel_pump_id', $pump)->count();
        $today = now()->toDateString();

        // The pump rate on file is Rs 90; today's bill says Rs 94.50. A driver records it as it is.
        $id = (int) $this->asDriverJson($ctx, 'POST', '/api/v1/driver/diesel-entries', $this->fill($ctx, $pump, $today, '94.50', '1100.0'))
            ->assertCreated()->assertJsonPath('data.diesel_entry.rate_per_litre', '94.50')
            ->assertJsonPath('data.diesel_entry.amount', '4725.00')->json('data.diesel_entry.id');
        $this->assertTrue((bool) DieselEntry::query()->findOrFail($id)->rate_overridden);
        $this->assertSame($rates, FuelPumpRate::query()->where('fuel_pump_id', $pump)->count(), 'A bill rate never changes the pump rates.');
        $this->asStaffJson($ctx, 'POST', '/api/v1/diesel-entries', $this->fill($ctx, $pump, $today, '95', '1200.0'))->assertCreated();

        // A verified entry still needs a reason to be changed.
        $this->asOwnerJson($ctx, 'POST', "/api/v1/diesel-entries/{$id}/verify")->assertOk();
        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/diesel-entries/{$id}", ['litres' => '51.000'])->assertStatus(422);
    }

    public function test_a_refused_offline_bill_is_corrected_and_sent_again_once(): void
    {
        $ctx = $this->seedOperationalFleet('PWE');
        $device = (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/sync/devices', ['device_uuid' => (string) Str::uuid(), 'platform' => 'android'])
            ->json('data.device.id');
        $entity = (string) Str::uuid();
        $push = fn (string $op, string $odometer) => $this->asOwnerJson($ctx, 'POST', '/api/v1/sync/push', ['sync_device_id' => $device, 'operations' => [[
            'operation_uuid' => $op, 'operation_type' => 'diesel.create', 'client_entity_uuid' => $entity,
            'payload' => $this->fill($ctx, (int) $ctx['pump']->id, now()->toDateString(), '94', $odometer, ['payment_mode' => 'cash']),
        ]]]);

        $this->asStaffJson($ctx, 'POST', '/api/v1/diesel-entries', $this->fill($ctx, (int) $ctx['pump']->id, now()->toDateString(), '94', '1200.0'))->assertCreated();
        $this->travel(1)->minutes();

        // The meter is below the last reading: refused, and the phone is told which field.
        $push((string) Str::uuid(), '1100.0')->assertOk()
            ->assertJsonPath('data.results.0.status', 'rejected')->assertJsonPath('data.results.0.error_code', 'odometer_too_low');
        $this->assertSame(0, DieselEntry::query()->where('client_uuid', $entity)->count());

        // Corrected on the phone and sent under a new operation id for the same entry; a repeat adds nothing.
        $retry = (string) Str::uuid();
        $push($retry, '1300.0')->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        $push($retry, '1300.0')->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        $push((string) Str::uuid(), '1300.0')->assertOk();
        $this->assertSame(1, DieselEntry::query()->where('client_uuid', $entity)->count());
    }
}
