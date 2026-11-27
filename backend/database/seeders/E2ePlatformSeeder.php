<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Disposable browser-test users. Refuses every database except transportpro_e2e.
 */
class E2ePlatformSeeder extends Seeder
{
    public function run(): void
    {
        if (DB::getDatabaseName() !== 'transportpro_e2e') {
            throw new RuntimeException('E2ePlatformSeeder only runs on transportpro_e2e.');
        }

        User::factory()->platformAdmin()->create([
            'name' => 'E2E Platform',
            'email' => 'e2e-platform@transportpro.test',
        ]);
        User::factory()->platformAdmin()->create([
            'name' => 'E2E MFA',
            'email' => 'e2e-mfa@transportpro.test',
        ]);
        User::factory()->create([
            'name' => 'E2E Owner',
            'email' => 'e2e-owner@transportpro.test',
            'is_platform_admin' => false,
            'platform_role' => null,
        ]);
    }
}
