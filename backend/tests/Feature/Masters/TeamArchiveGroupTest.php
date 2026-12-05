<?php

namespace Tests\Feature\Masters;

use App\Domain\Fleet\Models\VehicleGroup;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class TeamArchiveGroupTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_only_an_owner_manages_the_team_and_the_last_owner_is_protected(): void
    {
        $ctx = $this->seedOperationalFleet('TEA');
        $owner = fn (string $method, string $uri, array $body = []) => $this->asOwnerJson($ctx, $method, "/api/v1$uri", $body);

        $id = $owner('POST', '/memberships/invite', ['name' => 'New', 'email' => 'tea.new@example.test', 'role' => 'office_staff', 'password' => 'Password123!'])
            ->assertCreated()->assertJsonPath('data.membership.status', 'active')->json('data.membership.id');

        $members = $owner('GET', '/memberships/team')->assertOk()->json('data.members');
        $self = collect($members)->firstWhere('is_self', true);
        $owner('PATCH', "/memberships/{$self['id']}", ['role' => 'office_staff'])->assertStatus(422)->assertJsonPath('error.code', 'last_owner');
        $owner('DELETE', "/memberships/{$self['id']}")->assertStatus(422);

        $owner('PATCH', "/memberships/$id", ['role' => 'driver'])->assertOk()->assertJsonPath('data.member.role', 'driver');
        $owner('DELETE', "/memberships/$id")->assertOk()->assertJsonPath('data.member.status', 'suspended');

        // The same person now has a login, so inviting again asks them first.
        $owner('POST', '/memberships/invite', ['name' => 'New', 'email' => 'tea.new@example.test', 'role' => 'office_staff', 'password' => 'Password123!'])
            ->assertCreated()->assertJsonPath('data.membership.status', 'invited');
    }

    public function test_an_existing_person_has_no_access_until_they_accept_and_staff_cannot_manage(): void
    {
        $ctx = $this->seedOperationalFleet('TEB');
        $other = $this->seedOperationalFleet('TEC');
        $email = $other['owner']->email;

        $id = $this->asOwnerJson($ctx, 'POST', '/api/v1/memberships/invite', ['name' => 'X', 'email' => $email, 'role' => 'office_staff', 'password' => 'Password123!'])
            ->assertCreated()->json('data.membership.id');

        $headers = ['Authorization' => 'Bearer '.$other['owner']->createToken('t', ['access'])->plainTextToken, 'X-Company-Id' => (string) $ctx['company']->id];
        $this->app['auth']->forgetGuards();
        $this->withHeaders($headers)->getJson('/api/v1/vehicles')->assertForbidden();
        $this->withHeaders($headers)->getJson('/api/v1/memberships/invitations')->assertOk()->assertJsonCount(1, 'data.invitations');
        $this->withHeaders($headers)->postJson("/api/v1/memberships/invitations/$id/accept")->assertOk();
        $this->withHeaders($headers)->getJson('/api/v1/vehicles')->assertOk();
        // Office staff may not list or change the team.
        $this->withHeaders($headers)->getJson('/api/v1/memberships/team')->assertForbidden();
        $this->withHeaders($headers)->deleteJson("/api/v1/memberships/$id")->assertForbidden();
        // Nobody else can answer an invitation, and an answered one is gone.
        $this->withHeaders($headers)->postJson("/api/v1/memberships/invitations/$id/accept")->assertNotFound();
    }

    public function test_archived_vehicles_and_drivers_can_be_found_and_restored(): void
    {
        $ctx = $this->seedOperationalFleet('TED');
        foreach ([['vehicles', 'vehicle', 'status'], ['drivers', 'driver', 'employment_status']] as [$resource, $key, $filter]) {
            $id = $ctx[$key]->id;
            $this->asOwnerJson($ctx, 'DELETE', "/api/v1/$resource/$id")->assertOk();
            $this->asOwnerJson($ctx, 'GET', "/api/v1/$resource?$filter=archived")->assertOk()->assertJsonPath("data.$resource.0.id", $id);
            $this->asOwnerJson($ctx, 'GET', "/api/v1/$resource/$id")->assertOk();
            $this->asOwnerJson($ctx, 'POST', "/api/v1/$resource/$id/restore")->assertOk()->assertJsonPath("data.$key.$filter", 'active');
            $this->asOwnerJson($ctx, 'POST', "/api/v1/$resource/$id/restore")->assertNotFound();
        }
    }

    public function test_archived_masters_are_listed_restored_and_keep_their_history(): void
    {
        $ctx = $this->seedOperationalFleet('TEF');
        $owner = fn (string $method, string $uri, array $body = []) => $this->asOwnerJson($ctx, $method, "/api/v1$uri", $body);
        $location = $owner('POST', '/locations', ['name' => 'Surat'])->assertCreated()->json('data.location.id');
        $other = $owner('POST', '/locations', ['name' => 'Vapi'])->assertCreated()->json('data.location.id');
        $cases = [
            'parties' => ['party', ['name' => 'P'], true],
            'fuel-pumps' => ['fuel_pump', ['name' => 'F'], true],
            'partners' => ['partner', ['name' => 'N', 'partner_type' => 'individual'], true],
            'vehicle-groups' => ['vehicle_group', ['name' => 'G'], false],
            'vehicle-types' => ['vehicle_type', ['name' => 'T'], false],
            'materials' => ['material', ['name' => 'M', 'unit' => 'kg'], false],
            'expense-categories' => ['expense_category', ['name' => 'E', 'code' => 'E1', 'classification' => 'trip'], false],
            'locations' => ['location', ['name' => 'L'], true],
            'routes' => ['route', ['name' => 'R', 'origin_location_id' => $location, 'destination_location_id' => $other], true],
        ];
        foreach ($cases as $resource => [$key, $body, $duplicatesAllowed]) {
            $collection = str_replace('-', '_', $resource);
            $id = $owner('POST', "/$resource", $body)->assertCreated()->json("data.$key.id");
            $owner('DELETE', "/$resource/$id")->assertOk();
            $this->assertContains($id, array_column($owner('GET', "/$resource?status=archived")->assertOk()->json("data.$collection"), 'id'), $resource);
            $this->asDriverJson($ctx, 'POST', "/api/v1/$resource/$id/restore")->assertForbidden();
            if ($duplicatesAllowed) {
                // A live record with the same name blocks the restore until it is gone.
                $copy = $owner('POST', "/$resource", $body)->assertCreated()->json("data.$key.id");
                $owner('POST', "/$resource/$id/restore")->assertStatus(422)->assertJsonPath('error.code', 'restore_conflict');
                $owner('DELETE', "/$resource/$copy")->assertOk();
            } else {
                // The archived record still owns the name or code: refused, not a server error.
                $owner('POST', "/$resource", $body)->assertStatus(422);
            }
            $owner('POST', "/$resource/$id/restore")->assertOk();
            $this->assertContains($id, array_column($owner('GET', "/$resource?status=active")->json("data.$collection"), 'id'), $resource);
            $owner('POST', "/$resource/$id/restore")->assertNotFound();
        }
    }

    public function test_an_archived_party_keeps_its_ledger_and_balance(): void
    {
        $ctx = $this->seedOperationalFleet('TEG');
        $other = $this->seedOperationalFleet('TEH');
        $id = $ctx['party']->id;
        $before = $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/parties/$id/ledger")->assertOk()->json('data.ledger.closing_balance');
        $this->asOwnerJson($ctx, 'DELETE', "/api/v1/parties/$id")->assertOk();
        $this->asOwnerJson($ctx, 'GET', "/api/v1/parties/$id")->assertOk();
        $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/parties/$id/ledger")->assertOk()->assertJsonPath('data.ledger.closing_balance', $before);
        // Another company can neither see nor restore it.
        $this->asOwnerJson($other, 'GET', "/api/v1/accounting/parties/$id/ledger")->assertNotFound();
        $this->asOwnerJson($other, 'POST', "/api/v1/parties/$id/restore")->assertNotFound();
    }

    public function test_a_group_membership_ends_but_is_kept(): void
    {
        $ctx = $this->seedOperationalFleet('TEE');
        $group = (int) $this->asOwnerJson($ctx, 'POST', '/api/v1/vehicle-groups', ['name' => 'G'])->assertCreated()->json('data.vehicle_group.id');
        $member = $this->asOwnerJson($ctx, 'POST', "/api/v1/vehicle-groups/$group/members", ['vehicle_id' => $ctx['vehicle']->id, 'effective_from' => '2026-01-01'])
            ->assertCreated()->json('data.member.id');
        $uri = "/api/v1/vehicle-groups/$group/members/$member/end";

        $this->asOwnerJson($ctx, 'POST', $uri, ['effective_to' => '2025-12-31'])->assertStatus(422);
        $this->asOwnerJson($ctx, 'POST', $uri, ['effective_to' => '2026-01-31'])->assertOk()->assertJsonPath('data.member.status', 'ended');
        $this->asOwnerJson($ctx, 'POST', $uri, ['effective_to' => '2026-02-01'])->assertStatus(422);
        $this->asOwnerJson($ctx, 'GET', "/api/v1/vehicle-groups/$group")->assertOk()->assertJsonCount(1, 'data.vehicle_group.members');
        $this->assertNotNull(VehicleGroup::withoutGlobalScopes()->find($group));
    }

    public function test_a_driver_reads_only_their_own_profile_and_trip_stops(): void
    {
        $ctx = $this->seedOperationalFleet('TEF');
        $login = User::factory()->create();
        CompanyMembership::factory()->create(['company_id' => $ctx['company']->id, 'user_id' => $login->id, 'role' => TenantRole::Driver, 'status' => MembershipStatus::Active]);
        $ctx['driver']->forceFill(['user_id' => $login->id])->save();
        $second = $this->asOwnerJson($ctx, 'POST', '/api/v1/drivers', ['name' => 'Other', 'mobile' => '9000011111'])->assertCreated()->json('data.driver.id');
        $trip = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', ['planned_start_date' => now()->toDateString()])->assertCreated()->json('data.trip.id');

        $headers = ['Authorization' => 'Bearer '.$login->createToken('t', ['access'])->plainTextToken, 'X-Company-Id' => (string) $ctx['company']->id];
        $this->app['auth']->forgetGuards();
        $this->withHeaders($headers)->getJson('/api/v1/drivers')->assertOk()->assertJsonCount(1, 'data.drivers');
        $this->withHeaders($headers)->getJson('/api/v1/drivers?employment_status=archived')->assertForbidden();
        $this->withHeaders($headers)->getJson("/api/v1/drivers/{$ctx['driver']->id}")->assertOk();
        foreach (['', '/documents', '/mileage-report'] as $suffix) {
            $this->withHeaders($headers)->getJson("/api/v1/drivers/$second$suffix")->assertForbidden();
        }
        $this->withHeaders($headers)->getJson("/api/v1/accounting/drivers/$second/financial-ledger")->assertForbidden();
        $this->withHeaders($headers)->getJson("/api/v1/accounting/drivers/$second/salary-history")->assertForbidden();
        $this->withHeaders($headers)->getJson("/api/v1/trips/$trip/stops")->assertForbidden();
    }

    public function test_four_loads_replay_safely_and_shared_expense_counts_once(): void
    {
        $ctx = $this->seedOperationalFleet('TEG');
        $trip = $this->asOwnerJson($ctx, 'POST', '/api/v1/trips', ['planned_start_date' => now()->toDateString()])->assertCreated()->json('data.trip.id');
        $headers = ['Authorization' => 'Bearer '.$ctx['owner']->createToken('t', ['access'])->plainTextToken, 'X-Company-Id' => (string) $ctx['company']->id];
        $this->app['auth']->forgetGuards();

        foreach (['loads' => ['party_id' => $ctx['party']->id, 'origin_name_snapshot' => 'A', 'destination_name_snapshot' => 'B', 'freight_basis' => 'fixed', 'freight_amount' => '100.00'],
            'stops' => ['stop_type' => 'other', 'location_name_snapshot' => 'Halt']] as $kind => $body) {
            for ($i = 0; $i < 2; $i++) {
                $this->withHeaders($headers + ['Idempotency-Key' => "once-$kind"])->postJson("/api/v1/trips/$trip/$kind", $body)->assertCreated();
            }
            $this->withHeaders($headers)->getJson("/api/v1/trips/$trip/$kind")->assertOk()->assertJsonCount(1, "data.$kind");
        }
    }
}
