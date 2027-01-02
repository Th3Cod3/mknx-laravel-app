<?php

use App\Models\Billing\PaymentReference;
use App\Models\Members\AccessGrant;
use App\Models\Members\Person;
use App\Models\Memberships\Plan;
use App\Models\Memberships\Purchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('shows usable access only for the signed-in member and their children', function () {
    $member = User::factory()->create();
    $adult = $member->person;
    $child = Person::factory()->create(['type' => 'child']);
    $adult->children()->attach($child);
    $other = Person::factory()->create();
    $expiry = now()->addWeek();
    $grant = function (Person $person, string $reference, ?string $hold = null) use ($expiry): AccessGrant {
        $payment = PaymentReference::create(['provider_resource_id' => $reference, 'status' => 'paid']);

        return $person->accessGrants()->create([
            'payment_reference_id' => $payment->id,
            'kind' => 'stamp_card',
            'remaining_visits' => 3,
            'starts_at' => now()->subDay(),
            'ends_at' => $expiry,
            'access_hold' => $hold,
        ]);
    };
    $grant($adult, 'tr_adult');
    $grant($child, 'tr_child');
    $grant($adult, 'tr_held', 'pending_verification');
    $grant($other, 'tr_other');

    $this->actingAs($member)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->component('members/Dashboard')
            ->has('access.data', 2)
            ->where('access.data', fn ($rows) => $rows->pluck('person.id')->sort()->values()->all()
                === collect([$adult->id, $child->id])->sort()->values()->all())
            ->where('access.data.0.remaining_visits', 3)
            ->where('access.data.0.ends_at', $expiry->toIso8601String())
            ->missing('access.data.0.payment_reference_id')
            ->missing('access.data.0.person.email'));
});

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
