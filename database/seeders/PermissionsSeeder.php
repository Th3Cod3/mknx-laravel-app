<?php

namespace Database\Seeders;

use App\Models\Auth\Permission;
use App\Models\Auth\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class PermissionsSeeder extends Seeder
{
    /** Seed the application's database. */
    public function run(bool $sync = true): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = $this->getPermissionsRecursively((array) config('permissions'));
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission);
        }

        if ($sync) {
            Permission::query()->whereNotIn('name', $permissions)->delete();
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        $admin = Role::findOrCreate('admin');
        if ($sync) {
            $admin->syncPermissions($permissions);
        } else {
            $admin->givePermissionTo($permissions);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    /**
     * @param array<array-key, mixed> $permissions
     * @param list<string> $result
     *
     * @return list<string>
     */
    public function getPermissionsRecursively(array $permissions, string $concat = '', array &$result = []): array
    {
        foreach ($permissions as $section => $permission) {
            if (\is_array($permission)) {
                $this->getPermissionsRecursively($permission, $concat . $section . '.', $result);

                continue;
            }

            $result[] = $concat . $permission;
        }

        return $result;
    }
}
