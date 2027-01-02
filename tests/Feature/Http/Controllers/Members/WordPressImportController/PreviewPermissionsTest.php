<?php

use App\Models\Auth\Role;
use App\Models\User;
use App\Services\Auth\ImpersonationService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

it('only shows the import page to verified administrators outside impersonation', function () {
    $page = route('wordpress-import.index');
    $preview = route('wordpress-import.preview');
    $store = route('wordpress-import.store');
    $this->postJson($store)->assertUnauthorized();
    $this->get($page)->assertRedirect(route('login'));
    $this->postJson($preview)->assertUnauthorized();

    $staff = User::factory()->create();
    $staff->assignRole(Role::findOrCreate('staff'));
    $this->actingAs($staff)->get($page)->assertForbidden();
    $this->postJson($store)->assertForbidden();
    $this->postJson($preview)->assertForbidden();

    $admin = User::factory()->unverified()->create();
    $admin->assignRole(Role::findOrCreate('admin'));
    $this->actingAs($admin)->get($page)->assertRedirect(route('verification.notice'));
    $this->postJson($store)->assertForbidden();
    $this->postJson($preview)->assertForbidden();
    $admin->markEmailAsVerified();
    $this->get($page)->assertInertia(fn (Assert $view) => $view->component('members/WordPressImport'));

    $this->withSession([ImpersonationService::SESSION_KEY => $staff->id]);
    $this->postJson($store)->assertForbidden();
    $this->get($page)->assertForbidden();
    $this->postJson($preview)->assertForbidden();
});
