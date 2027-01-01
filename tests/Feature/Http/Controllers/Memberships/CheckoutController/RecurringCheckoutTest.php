<?php

use App\Models\Billing\BillingCustomer;
use App\Models\Billing\BillingSubscription;
use App\Models\Members\Person;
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

function pendingRecurringPurchase(User $buyer, Plan $plan, ?Person $child = null): Purchase
{
    return Purchase::create([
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

    $this->actingAs($buyer)->post(route('checkout.begin', $purchase))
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

    $this->actingAs($buyer)->post(route('checkout.begin', $purchase))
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

    $this->actingAs($buyer)->post(route('checkout.begin', $purchase))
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

    $this->actingAs($buyer)->post(route('checkout.begin', $purchase))->assertSessionHasErrors('payment');

    expect($purchase->refresh()->status)->toBe('expired');
    $this->assertDatabaseCount('payment_references', 1);
});

it('keeps the checkout reserved when Mollie cannot confirm cancellation', function (string $status) {
    $buyer = User::factory()->create();
    $purchase = pendingRecurringPurchase($buyer, recurringCheckoutPlan());
    recurringAttempt($purchase);
    $this->app->instance(MollieApiClient::class, MollieApiClient::fake([
        GetPaymentRequest::class => firstCharge($status),
        CancelPaymentRequest::class => firstCharge('open'),
    ]));

    $this->actingAs($buyer)->delete(route('checkout.cancel', $purchase))->assertSessionHasErrors('payment');

    expect($purchase->refresh()->status)->toBe('pending');
    $this->assertDatabaseCount('billing_subscriptions', 0);
})->with([
    'open',
    'pending',
    'authorized',
    'paid',
]);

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
