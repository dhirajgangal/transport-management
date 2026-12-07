<?php

namespace Tests\Feature\Platform;

use App\Domain\Tenancy\Enums\PlatformRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreatePlatformAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_super_admin_with_a_hashed_password(): void
    {
        $this->artisan('platform:create-admin')
            ->expectsQuestion('Full name', 'Ops Admin')
            ->expectsQuestion('Email', 'Ops@TransportPro.test')
            ->expectsQuestion('Password (min 12 characters)', 'a-long-test-password')
            ->expectsQuestion('Repeat the password', 'a-long-test-password')
            ->assertSuccessful();

        $admin = User::query()->where('email', 'ops@transportpro.test')->firstOrFail();
        $this->assertTrue($admin->is_platform_admin);
        $this->assertSame(PlatformRole::SuperAdmin, $admin->platform_role);
        $this->assertTrue(Hash::check('a-long-test-password', $admin->password));
        $this->assertDatabaseHas('audit_events', ['action' => 'platform.admin.created']);
    }

    public function test_it_refuses_a_short_password_and_an_existing_email(): void
    {
        User::factory()->create(['email' => 'taken@transportpro.test']);

        $this->artisan('platform:create-admin')
            ->expectsQuestion('Full name', 'Ops Admin')
            ->expectsQuestion('Email', 'taken@transportpro.test')
            ->expectsQuestion('Password (min 12 characters)', 'short')
            ->expectsQuestion('Repeat the password', 'short')
            ->assertFailed();

        $this->assertSame(1, User::query()->count());
    }
}
