<?php

namespace Tests\Feature\Masters;

use App\Domain\Fleet\Enums\PartnershipStatus;
use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\ExpenseCategory;
use App\Domain\Fleet\Models\Partner;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Services\ExpenseCategorySeederService;
use App\Domain\Parties\Models\Party;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_party_gstin_validation_and_opening_balance_type(): void
    {
        $tenant = $this->createTenantWithRoles('PT');

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', (string) $tenant['company']->id)
            ->postJson('/api/v1/parties', [
                'name' => 'Bad GST Party',
                'gstin' => 'INVALID',
            ])
            ->assertStatus(422);

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', (string) $tenant['company']->id)
            ->postJson('/api/v1/parties', [
                'name' => 'Shree Traders',
                'opening_balance' => '1500.00',
                'opening_balance_type' => 'receivable',
                'opening_balance_date' => '2025-09-01',
            ])
            ->assertCreated()
            ->assertJsonPath('data.party.opening_balance', '1500.00')
            ->assertJsonPath('data.party.opening_balance_type', 'receivable');
    }

    public function test_driver_cannot_access_parties(): void
    {
        $tenant = $this->createTenantWithRoles('PD');
        app(TenantContext::class)->set($tenant['company']->id);
        Party::factory()->create(['company_id' => $tenant['company']->id]);

        $this->actingAsMobile($tenant['driver'], $tenant['company'], TenantRole::Driver);
        $this->withHeader('X-Company-Id', (string) $tenant['company']->id)
            ->getJson('/api/v1/parties')
            ->assertForbidden();
    }

    public function test_fuel_pump_rate_history_and_applicable_rate(): void
    {
        $tenant = $this->createTenantWithRoles('FP');
        $cid = (string) $tenant['company']->id;

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $pumpId = $this->withHeader('X-Company-Id', $cid)
            ->postJson('/api/v1/fuel-pumps', ['name' => 'Highway Diesel'])
            ->assertCreated()
            ->json('data.fuel_pump.id');

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', $cid)
            ->postJson('/api/v1/fuel-pumps/'.$pumpId.'/rates', [
                'rate_per_litre' => '82.00',
                'effective_at' => '2025-01-01T00:00:00+05:30',
            ])
            ->assertCreated();

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', $cid)
            ->postJson('/api/v1/fuel-pumps/'.$pumpId.'/rates', [
                'rate_per_litre' => '85.50',
                'effective_at' => '2025-10-01T10:00:00+05:30',
            ])
            ->assertCreated();

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', $cid)
            ->getJson('/api/v1/fuel-pumps/'.$pumpId.'/applicable-rate?at='.urlencode('2025-09-15T12:00:00+05:30'))
            ->assertOk()
            ->assertJsonPath('data.rate.rate_per_litre', '82.00');

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', $cid)
            ->getJson('/api/v1/fuel-pumps/'.$pumpId.'/applicable-rate?at='.urlencode('2025-10-02T12:00:00+05:30'))
            ->assertOk()
            ->assertJsonPath('data.rate.rate_per_litre', '85.50');

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', $cid)
            ->getJson('/api/v1/fuel-pumps/'.$pumpId.'/rates')
            ->assertOk()
            ->assertJsonCount(2, 'data.rates');
    }

    public function test_active_partnership_must_total_100_percent(): void
    {
        $tenant = $this->createTenantWithRoles('PR');
        app(TenantContext::class)->set($tenant['company']->id);
        $cid = (string) $tenant['company']->id;

        $vehicle = Vehicle::factory()->create(['company_id' => $tenant['company']->id]);
        $p1 = Partner::factory()->create(['company_id' => $tenant['company']->id]);
        $p2 = Partner::factory()->create(['company_id' => $tenant['company']->id]);

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', $cid)
            ->postJson('/api/v1/vehicles/'.$vehicle->id.'/partnerships', [
                'effective_from' => '2025-09-01',
                'status' => PartnershipStatus::Active->value,
                'shares' => [
                    ['partner_id' => $p1->id, 'share_percent' => '50.00'],
                    ['partner_id' => $p2->id, 'share_percent' => '40.00'],
                ],
            ])
            ->assertStatus(422);

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', $cid)
            ->postJson('/api/v1/vehicles/'.$vehicle->id.'/partnerships', [
                'effective_from' => '2025-09-01',
                'status' => PartnershipStatus::Active->value,
                'shares' => [
                    ['partner_id' => $p1->id, 'share_percent' => '50.00'],
                    ['partner_id' => $p2->id, 'share_percent' => '50.00'],
                ],
            ])
            ->assertCreated()
            ->assertJsonCount(2, 'data.vehicle_partners');

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', $cid)
            ->postJson('/api/v1/vehicles/'.$vehicle->id.'/partnerships', [
                'effective_from' => '2025-11-01',
                'status' => PartnershipStatus::Draft->value,
                'shares' => [
                    ['partner_id' => $p1->id, 'share_percent' => '30.00'],
                ],
            ])
            ->assertCreated();
    }

    public function test_expense_categories_seeded_on_company_register(): void
    {
        $response = $this->postJson('/api/v1/auth/register-company', [
            'company_name' => 'Seed Cat Transport',
            'company_code' => 'SEEDCAT'.uniqid(),
            'owner_name' => 'Owner',
            'owner_email' => 'seedcat'.uniqid().'@example.com',
            'owner_mobile' => '98'.random_int(10000000, 99999999),
            'password' => 'Password1!',
            'password_confirmation' => 'Password1!',
        ])->assertCreated();

        $companyId = $response->json('data.company.id');
        app(TenantContext::class)->set($companyId);

        $count = ExpenseCategory::query()->where('company_id', $companyId)->count();
        $this->assertSame(count(ExpenseCategorySeederService::defaults()), $count);

        app(ExpenseCategorySeederService::class)->seedDefaultsForCompany($companyId);
        $this->assertSame($count, ExpenseCategory::query()->where('company_id', $companyId)->count());
    }

    public function test_vehicle_document_upload_and_expiry_listing(): void
    {
        Storage::fake('local');
        $tenant = $this->createTenantWithRoles('DOC');
        app(TenantContext::class)->set($tenant['company']->id);
        $vehicle = Vehicle::factory()->create(['company_id' => $tenant['company']->id]);
        $cid = (string) $tenant['company']->id;

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $file = UploadedFile::fake()->create('insurance.pdf', 100, 'application/pdf');

        $this->withHeader('X-Company-Id', $cid)
            ->post('/api/v1/vehicles/'.$vehicle->id.'/documents', [
                'file' => $file,
                'document_type' => 'insurance',
                'expires_on' => now()->addDays(10)->toDateString(),
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', $cid)
            ->getJson('/api/v1/documents/expirations?days=30')
            ->assertOk()
            ->assertJsonPath('data.warning_days', 30)
            ->assertJsonCount(1, 'data.documents');
    }

    public function test_driver_salary_hidden_in_driver_resource(): void
    {
        $tenant = $this->createTenantWithRoles('SAL');
        app(TenantContext::class)->set($tenant['company']->id, null, TenantRole::Driver->value);

        $driver = Driver::factory()->create([
            'company_id' => $tenant['company']->id,
            'user_id' => $tenant['driver']->id,
            'mobile' => $tenant['driver']->mobile,
            'salary_amount' => '18000.00',
            'salary_type' => 'monthly',
        ]);

        $this->actingAsMobile($tenant['driver'], $tenant['company'], TenantRole::Driver);
        $payload = $this->withHeader('X-Company-Id', (string) $tenant['company']->id)
            ->getJson('/api/v1/drivers/'.$driver->id)
            ->assertOk()
            ->json('data.driver');

        $this->assertArrayNotHasKey('salary_amount', $payload);
        $this->assertArrayNotHasKey('salary_type', $payload);
    }

    public function test_locations_routes_materials_crud(): void
    {
        $tenant = $this->createTenantWithRoles('LRM');
        $cid = (string) $tenant['company']->id;

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $origin = $this->withHeader('X-Company-Id', $cid)
            ->postJson('/api/v1/locations', [
                'name' => 'Ahmedabad Yard',
                'city' => 'Ahmedabad',
                'state' => 'Gujarat',
            ])
            ->assertCreated()
            ->json('data.location.id');

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $dest = $this->withHeader('X-Company-Id', $cid)
            ->postJson('/api/v1/locations', [
                'name' => 'Surat Market',
                'city' => 'Surat',
                'state' => 'Gujarat',
            ])
            ->assertCreated()
            ->json('data.location.id');

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', $cid)
            ->postJson('/api/v1/routes', [
                'name' => 'AMD-SUR',
                'origin_location_id' => $origin,
                'destination_location_id' => $dest,
                'estimated_distance_km' => '265.50',
            ])
            ->assertCreated();

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', $cid)
            ->postJson('/api/v1/materials', [
                'name' => 'Cement',
                'unit' => 'ton',
            ])
            ->assertCreated();

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->withHeader('X-Company-Id', $cid)
            ->getJson('/api/v1/masters/dropdowns')
            ->assertOk()
            ->assertJsonStructure(['data' => ['options' => ['vehicle_types', 'fuel_pumps', 'parties', 'locations', 'materials']]]);
    }
}
