<?php

namespace Tests\Feature;

use App\Models\Auth\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthorizationHelpersTest extends TestCase
{
    use RefreshDatabase;

    public function test_helpers_deny_guests_and_users_without_the_requested_permission(): void
    {
        Permission::findOrCreate('purchase.list');
        $this->assertNull(role()->{'purchase.list'});
        $this->assertFalse(userCan('purchase.list'));

        $user = User::factory()->create();
        $this->actingAs($user);
        $this->assertFalse(role()->{'purchase.list'});
        $this->assertFalse(userCan('purchase.list'));
        $this->assertSame($user->id, requiredAuthUser()->id);
    }

    public function test_helpers_respect_explicit_permission_grants(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('purchase.list'));
        $this->actingAs($user);

        $this->assertTrue(role()->{'purchase.list'});
        $this->assertTrue(userCan('purchase.list'));
        $this->assertFalse(userCan('plan.create'));
    }

    public function test_required_auth_user_rejects_guests_without_authentication_middleware(): void
    {
        Route::get('/test-required-auth-user', fn () => response()->json(['id' => requiredAuthUser()->id]));

        $this->get('/test-required-auth-user')->assertUnauthorized();
    }
}
