<?php

namespace Tests\Feature\Auth;

use App\Domain\Tenancy\Enums\TenantRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class CompanyLogoTest extends TestCase
{
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_owner_can_upload_and_download_private_company_logo(): void
    {
        Storage::fake('local');

        $tenant = $this->createTenantWithRoles('LOG');
        $file = UploadedFile::fake()->image('logo.png', 120, 120);

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->post('/api/v1/company/logo', [
            'logo' => $file,
        ], [
            'Accept' => 'application/json',
        ])->assertOk()
            ->assertJsonPath('data.company.has_logo', true);

        $path = $tenant['company']->fresh()->logo_path;
        $this->assertNotNull($path);
        Storage::disk('local')->assertExists($path);

        $this->actingAsMobile($tenant['owner'], $tenant['company'], TenantRole::Owner);
        $this->get('/api/v1/company/logo')
            ->assertOk();
    }
}
