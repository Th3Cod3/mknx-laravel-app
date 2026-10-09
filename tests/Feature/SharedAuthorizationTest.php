<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SharedAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_pages_share_effective_permissions_and_roles(): void
    {
        $user = User::factory()->create();
        $role = Role::findOrCreate('coach');
        $role->givePermissionTo(Permission::findOrCreate('class.view'));
        $user->assignRole($role);
        $user->givePermissionTo(Permission::findOrCreate('profile.update'));
        Permission::findOrCreate('billing.view');

        $this->actingAs($user)->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page
                ->where('auth.roles', ['coach'])
                ->where('auth.permissions', fn ($permissions) => collect($permissions)->sort()->values()->all() === ['class.view', 'profile.update']),
        );
    }

    public function test_guest_pages_share_empty_permissions_and_roles(): void
    {
        $this->get(route('login'))->assertInertia(
            fn (Assert $page) => $page
                ->where('auth.roles', [])
                ->where('auth.permissions', []),
        );
    }
}
