<?php

namespace Tests\Feature\Http\Development;

use App\Models\Auth\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ThemePreviewPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('development.theme'))->assertRedirect(route('login'));
    }

    public function test_regular_members_and_staff_cannot_preview_the_theme(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('development.theme'))->assertForbidden();

        $user->assignRole(Role::findOrCreate('staff'));
        $this->get(route('development.theme'))->assertForbidden();
    }

    public function test_admins_and_developers_can_preview_the_theme(): void
    {
        foreach (['admin', 'developer'] as $role) {
            $user = User::factory()->create();
            $user->assignRole(Role::findOrCreate($role));
            $this->actingAs($user)->get(route('development.theme'))->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('development/ThemePreview'));
        }
    }

    public function test_unverified_admins_must_verify_email_first(): void
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole(Role::findOrCreate('admin'));
        $this->actingAs($user)->get(route('development.theme'))->assertRedirect(route('verification.notice'));
    }
}
