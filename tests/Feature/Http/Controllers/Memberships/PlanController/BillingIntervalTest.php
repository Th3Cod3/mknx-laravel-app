<?php

use App\Models\Auth\Permission;
use App\Models\Memberships\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

function recurringPlanInput(string $interval): array
{
    return [
        'name' => 'Adult membership',
        'audience' => 'adult',
        'kind' => 'recurring',
        'price' => '40.00',
        'currency' => 'EUR',
        'billing_interval' => $interval,
        'terms' => 'Cancel before the next charge.',
        'active' => true,
    ];
}

it('saves recurring plan intervals within Mollie limits', function (string $interval) {
    $staff = User::factory()->create();
    $staff->givePermissionTo(Permission::findOrCreate('plan.create'));

    $this->actingAs($staff)->post(route('plans.store'), recurringPlanInput($interval))
        ->assertSessionHasNoErrors();

    expect(Plan::query()->sole()->billing_interval)->toBe($interval);
})->with([
    '1 day',
    '365 days',
    '1 week',
    '52 weeks',
    '1 month',
    '12 months',
]);

it('rejects invalid billing intervals before saving a plan', function (mixed $interval) {
    $staff = User::factory()->create();
    $staff->givePermissionTo(Permission::findOrCreate('plan.create'));

    $this->actingAs($staff)->post(route('plans.store'), [
        ...recurringPlanInput('1 month'), 'billing_interval' => $interval,
    ])->assertSessionHasErrors('billing_interval');

    $this->assertDatabaseCount('plans', 0);
})->with([
    null,
    '0 days',
    '1.5 weeks',
    '366 days',
    '53 weeks',
    '13 months',
    '2 years',
    '2 month',
    [['1 day']],
]);
