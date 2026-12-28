<?php

namespace Tests\Feature;

use App\Http\Resources\Auth\AuthenticatedUserResource;
use App\Models\Auth\Permission;
use App\Models\Auth\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SharedAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_pages_share_effective_permissions_and_roles(): void
    {
        $user = User::factory()->create();
        $person = $user->person()->firstOrFail();
        $role = Role::findOrCreate('coach');
        $role->givePermissionTo(Permission::findOrCreate('class.view'));
        $user->assignRole($role);
        $user->givePermissionTo(Permission::findOrCreate('profile.update'));
        Permission::findOrCreate('billing.view');

        $this->actingAs($user)->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page
                ->where('auth.user.id', $user->id)
                ->where('auth.user.person', [
                    'id' => $person->id,
                    'first_name' => $person->first_name,
                    'last_name' => $person->last_name,
                ])
                ->missing('auth.user.two_factor_secret')
                ->missing('auth.user.person.provisional_email')
                ->missing('auth.user.person.identity_review_status')
                ->where('auth.roles', ['coach'])
                ->where('auth.permissions', fn (Collection $permissions) => $permissions->sort()->values()->all() === ['class.view', 'profile.update']),
        );
    }

    public function test_guest_pages_share_empty_permissions_and_roles(): void
    {
        $this->get(route('login'))->assertInertia(
            fn (Assert $page) => $page
                ->where('auth.user', null)
                ->where('auth.roles', [])
                ->where('auth.permissions', []),
        );
    }

    public function test_the_shared_user_resource_omits_an_unloaded_person(): void
    {
        $user = User::factory()->create()->unsetRelation('person');

        $data = (new AuthenticatedUserResource($user))->response()->getData(true);

        $this->assertArrayNotHasKey('person', $data);
        $this->assertFalse($user->relationLoaded('person'));
    }
}
