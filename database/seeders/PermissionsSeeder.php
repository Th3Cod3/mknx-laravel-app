<?php

namespace Database\Seeders;

use App\Models\Auth\Permission;
use App\Models\Auth\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class PermissionsSeeder extends Seeder
{
    /** Seed the application's database. */
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = $this->getPermissionsRecursively((array) config('permissions'));
        $dbPermissions = Permission::all()->pluck('name')->toArray();
        $dbPermissions = array_flip($dbPermissions);

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission);
            unset($dbPermissions[$permission]);
        }

        Permission::whereIn('name', array_keys($dbPermissions))->delete();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        Role::findOrCreate('admin')->syncPermissions($permissions);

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
