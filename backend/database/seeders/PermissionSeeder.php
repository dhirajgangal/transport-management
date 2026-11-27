<?php

namespace Database\Seeders;

use App\Domain\Tenancy\Models\Permission;
use App\Domain\Tenancy\Models\RolePermission;
use App\Domain\Tenancy\Services\RolePermissionRegistry;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $slugs = collect(RolePermissionRegistry::map())->flatten()->unique()->values();

        foreach ($slugs as $slug) {
            Permission::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => str_replace('.', ' ', $slug),
                    'description' => 'Auto-seeded permission',
                ],
            );
        }

        RolePermission::query()->delete();

        foreach (RolePermissionRegistry::map() as $role => $permissions) {
            foreach ($permissions as $slug) {
                $permission = Permission::query()->where('slug', $slug)->firstOrFail();
                RolePermission::query()->create([
                    'role' => $role,
                    'permission_id' => $permission->id,
                ]);
            }
        }
    }
}
