<?php

namespace Tests\Feature\Operations;

use App\Domain\Trips\Models\TripAdvance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\Support\TransferTestHelpers;
use Tests\TestCase;

class ExpenseApprovalSettlementTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;
    use TransferTestHelpers;

    public function test_only_approved_expenses_reach_totals_and_settlement(): void
    {
        $ctx = $this->seedTransferFleet('EAS');
        $today = now()->toDateString();
        $trip = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id, 'driver_id' => $ctx['driver']->id, 'planned_start_date' => $today,
        ])->assertCreated()->json('data.trip.id');
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$trip}/start", ['odometer_start' => '1000.0'])->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$trip}/advances", [
            'amount' => '1000.00', 'advance_date' => $today, 'advance_kind' => 'initial', 'payment_mode' => 'cash',
        ])->assertCreated();
        $advance = (int) TripAdvance::query()->where('trip_id', $trip)->value('id');

        $claim = fn (string $amount) => $this->asDriverJson($ctx, 'POST', '/api/v1/driver/trip-expenses', [
            'trip_id' => $trip, 'expense_category_id' => $ctx['category']->id, 'amount' => $amount, 'expense_date' => $today,
        ])->assertCreated()->assertJsonPath('data.trip_expense.approval_status', 'pending')->json('data.trip_expense.id');
        $first = $claim('700.00');
        $second = $claim('900.00');
        $third = $claim('50.00');

        $this->asDriverJson($ctx, 'GET', "/api/v1/trip-expenses?trip_id={$trip}")->assertOk()
            ->assertJsonPath('data.totals.pending_amount', '1650.00')->assertJsonPath('data.totals.approved_amount', '0.00');

        $summary = fn () => $this->asOwnerJson($ctx, 'GET', "/api/v1/trips/{$trip}/advance-settlement")->assertOk();
        $summary()->assertJsonPath('data.advance_settlement.total_actual_expense_amount', '0.00')
            ->assertJsonPath('data.advance_settlement.pending_expense_amount', '1650.00');

        $this->asDriverJson($ctx, 'POST', "/api/v1/trip-expenses/{$first}/approve")->assertForbidden();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/trips/{$trip}/advance-settlements/post", [])
            ->assertStatus(422)->assertJsonPath('error.code', 'expenses_pending_approval');

        $this->asStaffJson($ctx, 'POST', "/api/v1/trip-expenses/{$first}/approve")->assertOk();
        $this->asStaffJson($ctx, 'POST', "/api/v1/trip-expenses/{$first}/approve")->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trip-expenses/{$first}/reject", ['reason' => 'x'])->assertStatus(409);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trip-expenses/{$third}/reject", ['reason' => 'No receipt'])->assertOk();

        $summary()->assertJsonPath('data.advance_settlement.total_actual_expense_amount', '700.00')
            ->assertJsonPath('data.advance_settlement.unused_advance_amount', '300.00')
            ->assertJsonPath('data.advance_settlement.rejected_expense_amount', '50.00');

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$trip}/advance-returns", ['amount' => '301.00', 'event_date' => $today])->assertStatus(422);
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trip-expenses/{$second}/approve")->assertOk();
        $summary()->assertJsonPath('data.advance_settlement.reimbursement_payable_amount', '600.00');

        $post = ['settlement_date' => $today];
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/trips/{$trip}/advance-settlements/post", $post)
            ->assertStatus(422)->assertJsonPath('error.code', 'advances_not_posted');
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/trip-advances/{$advance}/post", ['payment_account_id' => $ctx['cash']->id])->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/trips/{$trip}/advance-settlements/post", $post)->assertOk();
        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/trips/{$trip}/advance-settlements/post", $post)->assertOk();
        $settlement = $summary()->assertJsonPath('data.advance_settlement.posting_status', 'posted')->json('data.advance_settlement.settlement_id');
        $this->assertDatabaseCount('journal_entries', 3);

        $pay = "/api/v1/accounting/driver-advance-settlements/{$settlement}/reimbursement-payments";
        $body = ['amount' => '600.00', 'payment_date' => $today, 'payment_account_id' => $ctx['cash']->id, 'client_uuid' => (string) Str::uuid()];
        $this->asOwnerJson($ctx, 'POST', $pay, $body)->assertCreated();
        $this->asOwnerJson($ctx, 'POST', $pay, ['client_uuid' => (string) Str::uuid()] + $body)->assertStatus(422);
        $summary()->assertJsonPath('data.advance_settlement.outstanding_amount', '0.00');
        // Every trip line carries the trip's vehicle.
        $lines = DB::table('journal_entry_lines')->whereNotNull('trip_id');
        $this->assertSame([$ctx['vehicle']->id], $lines->distinct()->pluck('vehicle_id')->all());

        $this->asOwnerJson($ctx, 'PATCH', "/api/v1/trip-expenses/{$first}", ['amount' => '1.00'])->assertStatus(422);
        $this->asDriverJson($ctx, 'POST', '/api/v1/driver/trip-expenses', [
            'trip_id' => $trip, 'expense_category_id' => $ctx['category']->id, 'amount' => '5.00', 'expense_date' => $today,
        ])->assertStatus(422);
    }

    public function test_compensation_is_recorded_once_and_a_driver_sees_only_their_own_pay(): void
    {
        $ctx = $this->seedTransferFleet('EAC');
        $ctx['driver']->update(['compensation_type' => 'daily_rate_driver']);
        $trip = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id, 'driver_id' => $ctx['driver']->id, 'planned_start_date' => now()->toDateString(),
        ])->assertCreated()->json('data.trip.id');
        $this->asOwnerJson($ctx, 'POST', '/api/v1/driver-compensation/rates', [
            'compensation_type' => 'daily_rate_driver', 'daily_wage_amount' => '1400.00', 'effective_from' => '2026-01-01',
        ])->assertCreated();
        $body = ['departure_date' => '2026-11-02', 'return_date' => '2026-11-04'];

        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$trip}/compensation-entries", $body)->assertCreated()
            ->assertJsonPath('data.compensation_entry.days', 3)
            ->assertJsonPath('data.compensation_entry.amount', '4200.00');
        $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$trip}/compensation-entries", $body)->assertStatus(422);

        $this->asDriverJson($ctx, 'GET', '/api/v1/driver/compensation')->assertOk()
            ->assertJsonPath('data.driver_pay.driver_id', $ctx['driver']->id)
            ->assertJsonPath('data.driver_pay.compensation_entries.0.amount', '4200.00');
        $this->asDriverJson($ctx, 'GET', "/api/v1/drivers/{$ctx['driver']->id}/compensation")->assertForbidden();

        $salary = ['driver_id' => $ctx['driver']->id, 'period_label' => '2026-11', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'gross_amount' => '15000.00'];
        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/driver-salary-records', $salary + ['client_uuid' => (string) Str::uuid()])->assertCreated();
        $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/driver-salary-records', $salary + ['client_uuid' => (string) Str::uuid()])
            ->assertStatus(422)->assertJsonPath('error.code', 'salary_period_exists');
    }

    public function test_a_retried_salary_or_compensation_payment_pays_once(): void
    {
        $ctx = $this->seedTransferFleet('EAP');
        $ctx['driver']->update(['compensation_type' => 'daily_rate_driver']);
        $trip = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', [
            'vehicle_id' => $ctx['vehicle']->id, 'driver_id' => $ctx['driver']->id, 'planned_start_date' => now()->toDateString(),
        ])->assertCreated()->json('data.trip.id');
        $this->asOwnerJson($ctx, 'POST', '/api/v1/driver-compensation/rates', [
            'compensation_type' => 'daily_rate_driver', 'daily_wage_amount' => '1400.00', 'effective_from' => '2026-01-01',
        ])->assertCreated();
        $entry = $this->asOwnerJson($ctx, 'POST', "/api/v1/trips/{$trip}/compensation-entries", ['days' => 2])->assertCreated()->json('data.compensation_entry.id');
        $record = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/driver-salary-records', [
            'driver_id' => $ctx['driver']->id, 'period_label' => '2026-11', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'gross_amount' => '15000.00',
        ])->assertCreated()->json('data.driver_salary_record.id');

        foreach (["/api/v1/accounting/driver-compensation-entries/{$entry}/payments", "/api/v1/accounting/driver-salary-records/{$record}/payments"] as $path) {
            $key = (string) Str::uuid();
            $body = ['amount' => '100.00', 'payment_date' => now()->toDateString(), 'payment_account_id' => $ctx['cash']->id, 'client_uuid' => $key];
            $this->withHeader('Idempotency-Key', $key);
            $first = $this->asOwnerJson($ctx, 'POST', $path, $body)->assertSuccessful()->json('data');
            $this->assertEquals($first, $this->asOwnerJson($ctx, 'POST', $path, $body)->assertSuccessful()->json('data'));
        }

        $this->assertDatabaseHas('driver_compensation_entries', ['id' => $entry, 'paid_amount' => '100.00']);
        $this->assertDatabaseHas('driver_salary_records', ['id' => $record, 'paid_amount' => '100.00']);
        $this->assertDatabaseCount('driver_salary_payments', 1);
        // Daily compensation is a trip cost; monthly salary stays unallocated.
        $vehicles = fn (string $code) => DB::table('journal_entry_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('a.code', $code)->pluck('l.vehicle_id')->all();
        $this->assertSame([$ctx['vehicle']->id], $vehicles('5120'));
        $this->assertSame([null], $vehicles('5100'));
    }
}
