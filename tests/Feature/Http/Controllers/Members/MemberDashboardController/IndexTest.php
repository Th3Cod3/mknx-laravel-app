<?php

use App\Models\Memberships\Plan;
use App\Models\Memberships\Purchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('shows only the buyer’s pending payments with their original checkout links', function () {
    $buyer = User::factory()
        ->create();
    $plan = Plan::create([
        'name' => 'Junior',
        'kind' => 'recurring',
        'audience' => 'child',
        'active' => true,
        'price' => '40.00',
        'currency' => 'EUR',
        'billing_interval' => '1 month',
    ]);
    $this->actingAs($buyer)
        ->post(route('checkout.store'), [
            'plan_id' => $plan->id,
            'checkout_token' => (string) Str::uuid(),
            'terms_signature' => $plan->fresh()
                ->termsSignature(),
            'accepted_terms' => true,
            'children' => [
                ['first_name' => 'First', 'last_name' => 'Child'],
                ['first_name' => 'Second', 'last_name' => 'Child'],
            ],
        ])
        ->assertSessionHasNoErrors();
    [$pending, $closed] = Purchase::orderBy('id')
        ->get();
    $checkoutId = $pending->checkout_id;
    $closed->update(['status' => 'canceled']);

    $this->actingAs($buyer)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->has('pendingPayments.data', 1)
            ->where('pendingPayments.data.0.id', $pending->id)
            ->where('pendingPayments.data.0.checkout_id', $checkoutId)
            ->missing('pendingPayments.data.0.checkout_token'));

    $this->actingAs(User::factory()
        ->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->has('pendingPayments.data', 0));
});
