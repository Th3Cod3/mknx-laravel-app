<?php

use App\Enums\Memberships\Audience;
use App\Enums\Memberships\PlanKind;
use App\Models\Auth\Permission;
use App\Models\Auth\Role;
use App\Models\Memberships\Plan;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

it('seeds only adult and child monthly drafts and admin permissions outside local development', function () {
    $this->seed();

    $this->assertDatabaseEmpty('users');
    $this->assertDatabaseCount('plans', 2);
    foreach (['adult' => '40.00', 'child' => '25.00'] as $audience => $price) {
        $this->assertDatabaseHas('plans', [
            'audience' => $audience,
            'kind' => PlanKind::Recurring->value,
            'billing_interval' => '1 month',
            'currency' => 'EUR',
            'price' => $price,
            'active' => false,
        ]);
    }
    $terms = Plan::query()->pluck('terms', 'audience');
    expect($terms['adult'])->toContain('your own training', 'Monthly payments', 'Cancellation');
    expect($terms['child'])->toContain('each child', 'Monthly payments', 'Cancellation');
    expect(Role::findByName('admin')->hasPermissionTo('plan.list'))->toBeTrue();
});

it('fills a missing audience and preserves staff changes and custom grants on repeat runs', function () {
    $adult = Plan::create([
        'name' => 'Renamed membership',
        'audience' => Audience::Adult,
        'kind' => PlanKind::Recurring,
        'billing_interval' => '1 month',
        'currency' => 'EUR',
        'price' => '49.50',
        'terms' => 'Approved terms',
        'active' => true,
    ]);
    $original = $adult->refresh()->toArray();
    $admin = Role::findOrCreate('admin');
    $admin->givePermissionTo(Permission::findOrCreate('custom.view'));
    $this->seed();
    $plans = Plan::query()->orderBy('id')->get()->toArray();
    $this->travel(1)->minute();

    $this->seed();

    $this->assertDatabaseCount('plans', 2);
    $this->assertDatabaseHas('plans', ['audience' => 'child']);
    expect($adult->fresh()->toArray())->toBe($original);
    expect(Plan::query()->orderBy('id')->get()->toArray())->toBe($plans);
    expect($admin->fresh()->hasPermissionTo('custom.view'))->toBeTrue();
});

it('still removes obsolete permissions when explicitly synchronizing permissions', function () {
    Permission::findOrCreate('obsolete.view');

    $this->seed(PermissionsSeeder::class);

    $this->assertDatabaseMissing('permissions', ['name' => 'obsolete.view']);
    expect(Role::findByName('admin')->hasPermissionTo('plan.list'))->toBeTrue();
});
