<?php

namespace Tests\Feature\Masters;

use App\Domain\Fleet\Models\Location;
use App\Domain\Tenancy\Enums\TenantRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class LocationSuggestionsTest extends TestCase
{
    use RefreshDatabase;
    use TenantTestHelpers;

    private function as(array $tenant, string $who, TenantRole $role): static
    {
        $this->actingAsMobile($tenant[$who], $tenant['company'], $role);

        return $this->withHeader('X-Company-Id', (string) $tenant['company']->id);
    }

    public function test_a_new_place_is_saved_once_whatever_the_case_or_spacing(): void
    {
        $t = $this->createTenantWithRoles('LS');
        $this->as($t, 'owner', TenantRole::Owner)->postJson('/api/v1/locations', ['name' => '  Amreli ', 'city' => 'Amreli', 'state' => 'Gujarat'])
            ->assertCreated()->assertJsonPath('data.location.name', 'Amreli');
        $first = Location::query()->where('company_id', $t['company']->id)->firstOrFail();

        $this->as($t, 'staff', TenantRole::OfficeStaff)->postJson('/api/v1/locations', ['name' => 'AMRELI  ', 'city' => 'amreli', 'state' => 'GUJARAT'])
            ->assertStatus(422)->assertJsonPath('error.code', 'duplicate_location')->assertJsonPath('error.details.existing_id', $first->id);
        $this->assertSame(1, Location::query()->where('company_id', $t['company']->id)->count());

        // The same name in another state is a different place.
        $this->as($t, 'owner', TenantRole::Owner)->postJson('/api/v1/locations', ['name' => 'Amreli', 'city' => 'Amreli', 'state' => 'Other'])->assertCreated();
        $this->assertSame(2, Location::query()->where('company_id', $t['company']->id)->count());
    }

    public function test_drivers_cannot_add_places_and_companies_do_not_share_them(): void
    {
        $a = $this->createTenantWithRoles('LA');
        $b = $this->createTenantWithRoles('LB');
        $this->as($a, 'driver', TenantRole::Driver)->postJson('/api/v1/locations', ['name' => 'Surat'])->assertForbidden();
        $this->as($a, 'owner', TenantRole::Owner)->postJson('/api/v1/locations', ['name' => 'Surat'])->assertCreated();
        $this->as($b, 'owner', TenantRole::Owner)->getJson('/api/v1/locations?sort=usage&search=Surat')->assertOk()->assertJsonCount(0, 'data.locations');
        // The other company may save its own Surat.
        $this->as($b, 'owner', TenantRole::Owner)->postJson('/api/v1/locations', ['name' => 'Surat'])->assertCreated();
    }

    public function test_usage_order_and_search_by_city(): void
    {
        $t = $this->createTenantWithRoles('LU');
        $this->as($t, 'owner', TenantRole::Owner)->postJson('/api/v1/locations', ['name' => 'Deesa', 'state' => 'Gujarat'])->assertCreated();
        $this->as($t, 'owner', TenantRole::Owner)->postJson('/api/v1/locations', ['name' => 'Godown 4', 'city' => 'Ahmedabad', 'state' => 'Gujarat'])->assertCreated();

        $this->as($t, 'owner', TenantRole::Owner)->getJson('/api/v1/locations?sort=usage&search=ahmed')->assertOk()
            ->assertJsonCount(1, 'data.locations')->assertJsonPath('data.locations.0.name', 'Godown 4')->assertJsonPath('data.locations.0.usage_count', 0);
        $this->as($t, 'owner', TenantRole::Owner)->getJson('/api/v1/locations?sort=usage')->assertOk()->assertJsonPath('data.locations.0.name', 'Deesa');
    }
}
