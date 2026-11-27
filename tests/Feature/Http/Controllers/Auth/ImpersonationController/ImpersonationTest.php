<?php

namespace Tests\Feature\Http\Controllers\Auth\ImpersonationController;

use App\Models\Auth\Role;
use App\Models\User;
use App\Services\Auth\ImpersonationService;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ImpersonationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_verified_admins_can_list_users_or_start_impersonation(): void
    {
        $target = User::factory()->create();
        $this->get(route('impersonation.index'))->assertRedirect(route('login'));
        $this->post(route('impersonation.store'), ['user_id' => $target->id])->assertRedirect(route('login'));

        foreach ([null, 'staff', 'developer'] as $role) {
            $user = User::factory()->create();
            if ($role !== null) {
                $user->assignRole(Role::findOrCreate($role));
            }
            $this->actingAs($user)->get(route('impersonation.index'))->assertForbidden();
            $this->post(route('impersonation.store'), ['user_id' => $target->id])->assertForbidden();
            $this->assertAuthenticatedAs($user);
        }

        $admin = $this->admin();
        $admin->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($admin)->post(route('impersonation.store'), ['user_id' => $target->id])
            ->assertRedirect(route('verification.notice'));
    }

    public function test_admin_user_search_excludes_privileged_accounts_and_private_fields(): void
    {
        $admin = $this->admin();
        $otherAdmin = $this->admin();
        $developer = User::factory()->create();
        $developer->assignRole(Role::findOrCreate('developer'));
        $target = User::factory()->create(['email' => 'searchable@example.test']);

        $this->actingAs($admin)->get(route('impersonation.index'))
            ->assertInertia(fn (Assert $page) => $page->component('auth/Impersonation')
                ->has('users.data', 1)->where('users.data.0.id', $target->id)
                ->where('users.meta.current_page', 1)->where('users.meta.last_page', 1)->where('users.meta.total', 1)
                ->missing('users.data.0.password')->missing('users.data.0.remember_token'));
        $this->get(route('impersonation.index', ['search' => 'searchable']))
            ->assertInertia(fn (Assert $page) => $page->has('users.data', 1));
        $this->get(route('impersonation.index', ['search' => $otherAdmin->email]))
            ->assertInertia(fn (Assert $page) => $page->has('users.data', 0));
    }

    public function test_user_search_can_load_a_second_page_of_matching_users(): void
    {
        $admin = $this->admin();
        User::factory()->count(21)->sequence(fn (Sequence $sequence): array => [
            'email' => sprintf('pagination-%02d@example.test', $sequence->index),
        ])->create();
        User::factory()->create(['email' => 'unrelated@example.test']);

        $response = $this->actingAs($admin)->get(route('impersonation.index', ['search' => 'pagination-']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('users.data', 20)
                ->where('users.meta.per_page', 20)
                ->where('users.meta.total', 21));

        $this->get(route('impersonation.index', ['search' => 'pagination-', 'page' => 2]), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) $response->viewData('page')['version'],
            'X-Inertia-Partial-Component' => 'auth/Impersonation',
            'X-Inertia-Partial-Data' => 'users',
        ])->assertOk()
            ->assertJsonPath('props.users.meta.current_page', 2)
            ->assertJsonCount(1, 'props.users.data')
            ->assertJsonPath('props.users.data.0.email', 'pagination-20@example.test')
            ->assertJsonMissingPath('props.filters');
    }

    public function test_admin_cannot_impersonate_self_or_other_privileged_accounts(): void
    {
        $admin = $this->admin();
        $developer = User::factory()->create();
        $developer->assignRole(Role::findOrCreate('developer'));
        foreach ([$admin, $this->admin(), $developer] as $target) {
            $this->actingAs($admin)->post(route('impersonation.store'), ['user_id' => $target->id])->assertForbidden();
            $this->assertAuthenticatedAs($admin);
        }
    }

    public function test_start_requires_a_valid_target_user_id(): void
    {
        $admin = $this->admin();
        $url = route('impersonation.store');

        $this->actingAs($admin)->postJson($url)->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->postJson($url, ['user_id' => 'invalid'])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->postJson($url, ['user_id' => (string) Str::uuid7()])->assertNotFound();

        $this->assertAuthenticatedAs($admin);
    }

    public function test_admin_can_switch_to_user_and_return_with_fresh_isolated_sessions_and_audit_events(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();
        $rememberToken = $target->getRememberToken();

        $this->actingAs($admin)->withSession(['checkout_purchases' => ['admin-purchase'], 'auth.password_confirmed_at' => time()])
            ->post(route('impersonation.store'), ['user_id' => $target->id])->assertRedirect(route('dashboard'))
            ->assertSessionHas(ImpersonationService::SESSION_KEY, $admin->id)
            ->assertSessionMissing('checkout_purchases')->assertSessionMissing('auth.password_confirmed_at');
        $this->assertAuthenticatedAs($target);
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.id', $target->id)->where('auth.impersonating', true)->where('auth.roles', []));
        $this->get(route('impersonation.index'))->assertForbidden();

        $this->withSession(['checkout_purchases' => ['target-purchase']])->delete(route('impersonation.destroy'))
            ->assertRedirect(route('impersonation.index'))->assertSessionMissing(ImpersonationService::SESSION_KEY)
            ->assertSessionMissing('checkout_purchases');
        $this->assertAuthenticatedAs($admin);
        $this->assertSame($rememberToken, $target->fresh()->getRememberToken());
        foreach (['impersonation.started', 'impersonation.stopped'] as $event) {
            $this->assertDatabaseHas('activity_log', [
                'event' => $event, 'causer_id' => $admin->id, 'subject_id' => $target->id,
            ]);
        }
    }

    public function test_an_unverified_impersonated_user_can_still_return_to_admin(): void
    {
        $admin = $this->admin();
        $target = User::factory()->unverified()->create();
        $this->actingAs($admin)->post(route('impersonation.store'), ['user_id' => $target->id])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
        $this->delete(route('impersonation.destroy'))->assertRedirect(route('impersonation.index'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_nested_impersonation_and_stop_without_active_impersonation_are_rejected(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();
        $this->actingAs($admin)->delete(route('impersonation.destroy'))->assertConflict();
        $this->withSession([ImpersonationService::SESSION_KEY => $admin->id])
            ->post(route('impersonation.store'), ['user_id' => $target->id])->assertConflict();
        $this->assertAuthenticatedAs($admin);
    }

    public function test_revoked_admin_cannot_restore_admin_session(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();
        $this->actingAs($admin)->post(route('impersonation.store'), ['user_id' => $target->id]);
        $admin->removeRole('admin');

        $this->delete(route('impersonation.destroy'))->assertRedirect(route('login'))
            ->assertSessionMissing(ImpersonationService::SESSION_KEY);
        $this->assertGuest();
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('admin'));

        return $user;
    }
}
