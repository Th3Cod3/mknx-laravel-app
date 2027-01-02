<?php

use App\Models\Billing\BillingCustomer;
use App\Models\Billing\BillingSubscription;
use App\Models\Members\Person;
use App\Models\Memberships\Checkout;
use App\Models\Memberships\Plan;
use App\Models\Memberships\Purchase;
use App\Models\User;
use App\Services\Billing\MollieCheckoutService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Mollie\Api\Fake\MockResponse;
use Mollie\Api\Fake\SequenceMockResponse;
use Mollie\Api\Http\Requests\CancelPaymentRequest;
use Mollie\Api\Http\Requests\CreatePaymentRequest;
use Mollie\Api\Http\Requests\CreateSubscriptionRequest;
use Mollie\Api\Http\Requests\GetPaymentRequest;
use Mollie\Api\MollieApiClient;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

beforeEach(function (): void {
    config(['mollie.key' => 'test_1234567890']);
    $this->app->instance(MollieApiClient::class, MollieApiClient::fake());
});

function recurringCheckoutPlan(string $audience = 'adult'): Plan
{
    return Plan::create([
        'name' => 'Monthly',
        'kind' => 'recurring',
        'audience' => $audience,
        'price' => '40.00',
        'currency' => 'EUR',
        'billing_interval' => '1 month',
        'active' => true,
    ]);
}

/**
 * @return array{checkout_token: string, plan_id: string, terms_signature: string, accepted_terms: true}
 */
function recurringCheckoutInput(Plan $plan): array
{
    return [
        'checkout_token' => (string) Str::uuid(),
        'plan_id' => $plan->id,
        'terms_signature' => $plan->fresh()
            ->termsSignature(),
        'accepted_terms' => true,
    ];
}

function pendingRecurringPurchase(User $buyer, Plan $plan, ?Person $child = null): Purchase
{
    $purchase = Purchase::create([
        'buyer_user_id' => $buyer->id,
        'person_id' => $child?->id ?? $buyer->person_id,
        'plan_id' => $plan->id,
        'checkout_token' => Str::uuid() . '-0',
        'plan_name' => $plan->name,
        'kind' => 'recurring',
        'price' => $plan->price,
        'currency' => 'EUR',
        'billing_interval' => '1 month',
    ])
        ->refresh();
    createOriginalCheckout($purchase);

    return $purchase;
}

function recurringAttempt(Purchase $purchase, string $id = 'tr_first'): void
{
    BillingCustomer::firstOrCreate(['payer_user_id' => $purchase->buyer_user_id, 'provider_customer_id' => 'cst_buyer']);
    $purchase->payments()
        ->create(['provider_resource_id' => $id, 'checkout_url' => 'https://www.mollie.com/checkout/first']);
}

function firstCharge(string $status, string $id = 'tr_first'): MockResponse
{
    return MockResponse::ok([
        'resource' => 'payment',
        'id' => $id,
        'customerId' => 'cst_buyer',
        'status' => $status,
        'amount' => ['currency' => 'EUR', 'value' => '40.00'],
        'isCancelable' => $status === 'open',
        'paidAt' => $status === 'paid' ? now()->toIso8601String() : null,
        '_links' => ['checkout' => ['href' => 'https://www.mollie.com/checkout/first']],
    ]);
}

it('resumes one hosted payment across tabs and rejects changed terms until cancellation', function () {
    $buyer = User::factory()
        ->create();
    $plan = recurringCheckoutPlan();
    BillingCustomer::create(['payer_user_id' => $buyer->id, 'provider_customer_id' => 'cst_buyer']);
    $client = MollieApiClient::fake([
        CreatePaymentRequest::class => firstCharge('open'),
        GetPaymentRequest::class => new SequenceMockResponse(firstCharge('open'), firstCharge('open'), firstCharge('open')),
    ]);
    $this->app->instance(MollieApiClient::class, $client);

    $this->actingAs($buyer)
        ->post(route('checkout.store'), recurringCheckoutInput($plan))
        ->assertRedirect('https://www.mollie.com/checkout/first');
    $resume = recurringCheckoutInput($plan);
    $this->post(route('checkout.store'), $resume)
        ->assertRedirect('https://www.mollie.com/checkout/first');
    $this->post(route('checkout.store'), $resume)->assertRedirect(route('dashboard'));
    $plan->update(['terms' => 'Updated terms']);
    $this->post(route('checkout.store'), recurringCheckoutInput($plan))
        ->assertSessionHasErrors('plan_id');

    $this->assertDatabaseCount('purchases', 1);
    $this->assertDatabaseCount('payment_references', 1);
    $client->assertSentCount(4);
});

it('blocks ineligible recurring payment links before contacting Mollie', function (string $reason) {
    $buyer = User::factory()->create();
    $purchase = pendingRecurringPurchase($buyer, recurringCheckoutPlan());
    recurringAttempt($purchase);
    $attempt = $purchase->payments()->sole();
    $attempt->update(match ($reason) {
        'other provider' => ['provider' => 'other'],
        'other resource' => ['resource_type' => 'refund'],
        'confirmed' => ['confirmed_at' => now()],
        'staff review' => ['status' => 'requires_review'],
        'subscription linked' => ['billing_subscription_id' => $purchase->subscription()->create([
            'billing_customer_id' => BillingCustomer::sole()->id,
            'status' => 'canceled',
        ])->id],
    });
    $client = MollieApiClient::fake();
    $this->app->instance(MollieApiClient::class, $client);

    $this->actingAs($buyer)
        ->post(route('checkout.begin', [$purchase->checkout_id, $purchase]))
        ->assertSessionHasErrors(['payment' => 'This payment requires staff review.']);

    expect($purchase->refresh()->status)->toBe('pending');
    expect($purchase->payments()->sole()->id)->toBe($attempt->id);
    $client->assertSentCount(0);
})->with(['other provider', 'other resource', 'confirmed', 'staff review', 'subscription linked']);

it('checks every recurring reference before resuming an open payment', function () {
    $buyer = User::factory()->create();
    $purchase = pendingRecurringPurchase($buyer, recurringCheckoutPlan());
    recurringAttempt($purchase);
    $purchase->payments()->create(['provider_resource_id' => 'tr_other', 'provider' => 'other']);
    $client = MollieApiClient::fake([GetPaymentRequest::class => firstCharge('open')]);
    $this->app->instance(MollieApiClient::class, $client);

    $this->actingAs($buyer)
        ->post(route('checkout.begin', [$purchase->checkout_id, $purchase]))
        ->assertSessionHasErrors(['payment' => 'This payment requires staff review.']);

    $client->assertSentCount(0);
});

it('resumes a verified open recurring payment only after checking the other attempt', function () {
    $buyer = User::factory()->create();
    $purchase = pendingRecurringPurchase($buyer, recurringCheckoutPlan());
    recurringAttempt($purchase);
    $purchase->payments()->create(['provider_resource_id' => 'tr_second']);
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => new SequenceMockResponse(firstCharge('open'), firstCharge('expired', 'tr_second')),
    ], true);
    $this->app->instance(MollieApiClient::class, $client);

    $this->actingAs($buyer)
        ->post(route('checkout.begin', [$purchase->checkout_id, $purchase]))
        ->assertRedirect('https://www.mollie.com/checkout/first');

    expect($purchase->refresh()->status)->toBe('pending');
    $this->assertDatabaseHas('payment_references', ['provider_resource_id' => 'tr_second', 'status' => 'expired']);
    $client->assertSentCount(2);
});

it('closes a stale billing link even without a webhook', function () {
    $buyer = User::factory()->create();
    $purchase = pendingRecurringPurchase($buyer, recurringCheckoutPlan());
    recurringAttempt($purchase);
    $this->app->instance(MollieApiClient::class, MollieApiClient::fake([GetPaymentRequest::class => firstCharge('expired')]));

    $this->actingAs($buyer)
        ->post(route('checkout.begin', [$purchase->checkout_id, $purchase]))
        ->assertSessionHasErrors('payment');

    expect($purchase->refresh()->status)->toBe('expired');
    $this->assertDatabaseCount('payment_references', 1);
});

it('reserves each selected child once and keeps siblings independent', function () {
    $buyer = User::factory()
        ->create();
    $children = Person::factory()
        ->count(2)
        ->create(['type' => 'child']);
    $buyer->person->children()
        ->attach($children);
    $plan = recurringCheckoutPlan('child');
    $input = recurringCheckoutInput($plan);
    $child = ['id' => $children[0]->id];
    $this->actingAs($buyer)
        ->post(route('checkout.store'), $input + ['children' => [$child, $child]])
        ->assertSessionHasErrors('children');
    $input['children'] = [$child, ['id' => $children[1]->id]];
    $this->post(route('checkout.store'), $input)
        ->assertSessionHasNoErrors();
    $first = Purchase::where('person_id', $children[0]->id)
        ->sole();
    $this->post(route('checkout.store'), $input)
        ->assertRedirect(route('checkout.pay', [Checkout::sole()->id, $first]));
    $this->delete(route('checkout.cancel', [$first->checkout_id, $first]))
        ->assertRedirect(route('membership'));
    $this->assertDatabaseCount('purchases', 2);
    $this->assertDatabaseHas('purchases', ['person_id' => $children[1]->id, 'status' => 'pending']);
});

it('releases an abandoned checkout only after verifying the terminal status', function (string $status) {
    $buyer = User::factory()
        ->create();
    $previous = pendingRecurringPurchase($buyer, recurringCheckoutPlan());
    recurringAttempt($previous);
    $this->app->instance(MollieApiClient::class, MollieApiClient::fake([
        GetPaymentRequest::class => firstCharge($status),
        CreatePaymentRequest::class => firstCharge('open', 'tr_new'),
    ]));

    $this->actingAs($buyer)
        ->post(route('checkout.store'), recurringCheckoutInput(recurringCheckoutPlan()))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($previous->refresh()->status)->toBe($status);
    $this->assertDatabaseCount('purchases', 2);
    $this->post(route('checkout.begin', [$previous->checkout_id, $previous]))
        ->assertConflict();
})->with(['expired', 'failed', 'canceled']);

it('requires the payer to cancel an open Mollie payment before switching plans', function () {
    $buyer = User::factory()
        ->create();
    $previous = pendingRecurringPurchase($buyer, recurringCheckoutPlan());
    $next = recurringCheckoutPlan();
    recurringAttempt($previous);
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => new SequenceMockResponse(firstCharge('open'), firstCharge('open')),
        CancelPaymentRequest::class => firstCharge('canceled'),
        CreatePaymentRequest::class => firstCharge('open', 'tr_new'),
    ]);
    $this->app->instance(MollieApiClient::class, $client);

    $this->actingAs(User::factory()
        ->create())
        ->delete(route('checkout.cancel', [$previous->checkout_id, $previous]))
        ->assertForbidden();
    $this->actingAs($buyer)
        ->post(route('checkout.store'), recurringCheckoutInput($next))
        ->assertSessionHasErrors('plan_id');
    $this->delete(route('checkout.cancel', [$previous->checkout_id, $previous]))
        ->assertRedirect(route('membership'));
    $this->post(route('checkout.begin', [$previous->checkout_id, $previous]))
        ->assertConflict();
    $this->post(route('checkout.store'), recurringCheckoutInput($next))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($previous->refresh()->status)->toBe('canceled');
    $this->assertDatabaseHas('payment_references', ['provider_resource_id' => 'tr_first', 'status' => 'canceled']);
    $client->assertSentCount(4);
});

it('keeps the checkout reserved when Mollie cannot confirm cancellation', function (string $status) {
    $buyer = User::factory()->create();
    $purchase = pendingRecurringPurchase($buyer, recurringCheckoutPlan());
    recurringAttempt($purchase);
    $this->app->instance(MollieApiClient::class, MollieApiClient::fake([
        GetPaymentRequest::class => firstCharge($status),
        CancelPaymentRequest::class => firstCharge('open'),
    ]));

    $this->actingAs($buyer)
        ->delete(route('checkout.cancel', [$purchase->checkout_id, $purchase]))
        ->assertSessionHasErrors('payment');

    expect($purchase->refresh()->status)->toBe('pending');
    $this->assertDatabaseCount('billing_subscriptions', 0);
})->with([
    'open',
    'pending',
    'authorized',
    'paid',
]);

it('protects a child across payers and still lets the owner cancel before starting payment', function () {
    $first = User::factory()
        ->create();
    $second = User::factory()
        ->create();
    $child = Person::factory()
        ->create(['type' => 'child']);
    $first->person->children()
        ->attach($child);
    $second->person->children()
        ->attach($child);
    $plan = recurringCheckoutPlan('child');
    $purchase = pendingRecurringPurchase($first, $plan, $child);
    $input = [...recurringCheckoutInput($plan), 'children' => [['id' => $child->id]]];

    $this->actingAs($second)
        ->post(route('checkout.store'), $input)
        ->assertSessionHasErrors(['plan_id' => 'This member already has a pending checkout.']);
    $this->assertDatabaseCount('purchases', 1);
    $this->actingAs($first)
        ->delete(route('checkout.cancel', [$purchase->checkout_id, $purchase]))
        ->assertRedirect(route('membership'));
    expect($purchase->refresh()->status)->toBe('canceled');
});

it('blocks an imported subscription even without a linked payment', function (string $status) {
    $buyer = User::factory()->create();
    $plan = recurringCheckoutPlan();
    $purchase = pendingRecurringPurchase($buyer, $plan);
    $purchase->update(['billing_origin' => 'wordpress', 'status' => 'paid']);
    $customer = BillingCustomer::create(['payer_user_id' => $buyer->id, 'provider_customer_id' => 'cst_wp', 'billing_origin' => 'wordpress']);
    $purchase->subscription()->create([
        'billing_customer_id' => $customer->id,
        'status' => $status,
        'billing_origin' => 'wordpress',
        'billing_owner' => 'wordpress',
    ]);

    $this->actingAs($buyer)->post(route('checkout.store'), recurringCheckoutInput($plan))->assertSessionHasErrors('plan_id');

    $this->assertDatabaseCount('purchases', 1);
})->with(['active', 'pending']);

function pendingFixedPurchase(User $buyer, ?Person $child = null): Purchase
{
    $fixed = Plan::create([
        'name' => '30 days',
        'kind' => 'fixed',
        'audience' => $child ? 'child' : 'adult',
        'duration_days' => 30,
        'price' => '40.00',
        'currency' => 'EUR',
        'active' => true,
    ]);
    $purchase = Purchase::create([
        'buyer_user_id' => $buyer->id,
        'person_id' => $child?->id ?? $buyer->person_id,
        'plan_id' => $fixed->id,
        'checkout_token' => (string) Str::uuid(),
        'plan_name' => $fixed->name,
        'kind' => $fixed->kind,
        'price' => $fixed->price,
        'currency' => 'EUR',
        'duration_days' => 30,
    ]);
    createOriginalCheckout($purchase);
    $purchase->payments()
        ->create(['provider_resource_id' => 'tr_fixed']);

    return $purchase;
}

it('blocks a conflicting membership at checkout, payment start and late confirmation', function (bool $hasSubscription, string $reason) {
    $buyer = User::factory()
        ->create();
    $monthly = recurringCheckoutPlan();
    $subscription = pendingRecurringPurchase($buyer, $monthly);
    recurringAttempt($subscription, 'tr_monthly');
    $oneTime = pendingFixedPurchase($buyer);
    $firstId = $hasSubscription ? 'tr_monthly' : 'tr_fixed';
    $lateId = $hasSubscription ? 'tr_fixed' : 'tr_monthly';
    $blockedPurchase = $hasSubscription ? $oneTime : $subscription;
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => new SequenceMockResponse(firstCharge('paid', $firstId), firstCharge('paid', $lateId)),
        CreateSubscriptionRequest::class => MockResponse::created(['resource' => 'subscription', 'id' => 'sub_one', 'status' => 'active']),
    ]);
    $this->app->instance(MollieApiClient::class, $client);
    $service = app(MollieCheckoutService::class);
    $service->sync($firstId);

    $this->actingAs($buyer)
        ->post(route('checkout.store'), recurringCheckoutInput($blockedPurchase->plan))
        ->assertSessionHasErrors(['plan_id' => $reason]);
    $this->post(route('checkout.begin', [$blockedPurchase->checkout_id, $blockedPurchase]))
        ->assertSessionHasErrors(['payment' => $reason]);
    $this->assertDatabaseCount('purchases', 2);
    $client->assertSentCount($hasSubscription ? 2 : 1);

    $service->sync($lateId);

    $this->assertDatabaseHas('payment_references', [
        'provider_resource_id' => $lateId, 'status' => 'requires_review', 'confirmed_at' => null,
    ]);
    $this->assertDatabaseHas('purchases', ['id' => $blockedPurchase->id, 'status' => 'requires_review']);
    $this->assertDatabaseCount('access_grants', 1);
    $this->assertDatabaseCount('billing_subscriptions', $hasSubscription ? 1 : 0);
})->with([
    'subscription blocks fixed' => [true, 'This member already has an active or pending subscription. You can buy a fixed-duration membership once the subscription ends.'],
    'fixed blocks subscription' => [false, 'This member has an active fixed-duration membership. You can extend it now or wait until it expires to buy a recurring subscription.'],
]);

it('identifies the child with fixed access and allows a subscription when that access expires', function () {
    $guardian = User::factory()
        ->create();
    $child = Person::factory()
        ->create(['type' => 'child', 'first_name' => 'Alex']);
    $guardian->person->children()
        ->attach($child);
    $plan = recurringCheckoutPlan('child');
    pendingFixedPurchase($guardian, $child);
    BillingCustomer::create(['payer_user_id' => $guardian->id, 'provider_customer_id' => 'cst_buyer']);
    $this->app->instance(MollieApiClient::class, MollieApiClient::fake([
        GetPaymentRequest::class => firstCharge('paid', 'tr_fixed'),
        CreatePaymentRequest::class => firstCharge('open'),
    ]));
    app(MollieCheckoutService::class)
        ->sync('tr_fixed');
    $input = recurringCheckoutInput($plan) + ['children' => [['id' => $child->id]]];

    $this->actingAs($guardian)
        ->post(route('checkout.store'), $input)
        ->assertSessionHasErrors([
            'plan_id' => 'Alex: This member has an active fixed-duration membership. You can extend it now or wait until it expires to buy a recurring subscription.',
        ]);
    $this->assertDatabaseCount('purchases', 1);

    $grant = $child->accessGrants()
        ->sole();
    $this->travelTo($grant->ends_at);
    $this->post(route('checkout.store'), $input)
        ->assertRedirect('https://www.mollie.com/checkout/first');
});

it('records a second successful first charge for review exactly once without adding access', function () {
    $buyer = User::factory()
        ->create();
    $plan = recurringCheckoutPlan();
    $first = pendingRecurringPurchase($buyer, $plan);
    $second = pendingRecurringPurchase($buyer, $plan);
    recurringAttempt($first);
    recurringAttempt($second, 'tr_second');
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => new SequenceMockResponse(firstCharge('paid'), firstCharge('paid', 'tr_second'), firstCharge('paid', 'tr_second')),
        CreateSubscriptionRequest::class => MockResponse::created(['resource' => 'subscription', 'id' => 'sub_one', 'status' => 'active']),
    ]);
    $this->app->instance(MollieApiClient::class, $client);
    Log::spy();

    $service = app(MollieCheckoutService::class);
    $service->sync('tr_first');
    $service->sync('tr_second');
    $service->sync('tr_second');

    expect(BillingSubscription::sole()->purchase_id)
        ->toBe($first->id);
    $this->assertDatabaseCount('access_grants', 1);
    $this->assertDatabaseHas('payment_references', ['provider_resource_id' => 'tr_second', 'status' => 'requires_review', 'confirmed_at' => null]);
    expect($second->refresh()->status)
        ->toBe('requires_review');
    Log::shouldHaveReceived('warning')
        ->once();
    $client->assertSentCount(4);
});
