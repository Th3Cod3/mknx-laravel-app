<?php

use App\Models\Memberships\Plan;
use App\Models\Memberships\Purchase;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Mollie\Api\Fake\MockResponse;
use Mollie\Api\Fake\SequenceMockResponse;
use Mollie\Api\Http\PendingRequest;
use Mollie\Api\Http\Requests\CancelPaymentRequest;
use Mollie\Api\Http\Requests\CreateCustomerRequest;
use Mollie\Api\Http\Requests\CreatePaymentRequest;
use Mollie\Api\Http\Requests\GetPaymentRequest;
use Mollie\Api\MollieApiClient;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

beforeEach(function () {
    config(['mollie.key' => 'test_1234567890']);
});

function hostedPurchase(User $buyer, string $kind = 'recurring'): Purchase
{
    $details = [
        'kind' => $kind,
        'price' => '40.00',
        'currency' => 'EUR',
        'billing_interval' => $kind === 'recurring' ? '2 weeks' : null,
        'duration_days' => $kind === 'recurring' ? null : 30,
    ];
    $plan = Plan::create([...$details, 'name' => 'Training', 'audience' => 'adult']);

    $purchase = Purchase::create([
        ...$details,
        'buyer_user_id' => $buyer->id,
        'person_id' => $buyer->person_id,
        'plan_id' => $plan->id,
        'plan_name' => $plan->name,
        'checkout_token' => (string) Str::uuid(),
    ]);
    createOriginalCheckout($purchase);

    return $purchase;
}

function hostedCharge(string $status, string $id = 'tr_hosted'): MockResponse
{
    return MockResponse::ok([
        'resource' => 'payment',
        'id' => $id,
        'status' => $status,
        'isCancelable' => $status === 'open',
        'customerId' => 'cst_hosted',
        'amount' => ['currency' => 'EUR', 'value' => '40.00'],
        'paidAt' => $status === 'paid' ? now()->toIso8601String() : null,
        '_links' => ['checkout' => ['href' => 'https://www.mollie.com/checkout/hosted']],
    ]);
}

it('allows only the verified buyer to view, start, cancel or return from a payment', function () {
    $purchase = hostedPurchase(User::factory()->create());
    $client = MollieApiClient::fake();
    app()->instance(MollieApiClient::class, $client);

    $this->get(route('checkout.pay', [$purchase->checkout_id, $purchase]))
        ->assertRedirect(route('login'));
    $this->actingAs(User::factory()
        ->unverified()
        ->create())
        ->post(route('checkout.begin', [$purchase->checkout_id, $purchase]))
        ->assertRedirect(route('verification.notice'));
    $this->actingAs(User::factory()
        ->create())
        ->get(route('checkout.pay', [$purchase->checkout_id, $purchase]))
        ->assertForbidden();
    $this->post(route('checkout.begin', [$purchase->checkout_id, $purchase]))
        ->assertForbidden();
    $this->delete(route('checkout.cancel', [$purchase->checkout_id, $purchase]))
        ->assertForbidden();
    $this->get(route('checkout.return', [$purchase->checkout_id, $purchase]))
        ->assertForbidden();
    $client->assertSentCount(0);
});

it('shows the saved price and billing interval without exposing checkout credentials', function () {
    $this->withoutVite();
    $buyer = User::factory()->create();
    $purchase = hostedPurchase($buyer);
    $purchase->plan->update(['price' => '50.00', 'billing_interval' => '1 month']);

    $this->actingAs($buyer)
        ->get(route('checkout.pay', [$purchase->checkout_id, $purchase]))
        ->assertInertia(fn (Assert $page) => $page->component('billing/Payment')
            ->where('purchase.price', '40.00')
            ->where('purchase.billing_interval', '2 weeks')
            ->where('purchase.person.name', $buyer->person->name)
            ->missing('purchase.checkout_token')
            ->missing('purchase.payments'));
});

it('reuses the hosted link and verifies a one-time payment once across return and webhook', function () {
    $buyer = User::factory()->create();
    $purchase = hostedPurchase($buyer, 'fixed');
    $client = MollieApiClient::fake([
        CreatePaymentRequest::class => static function (PendingRequest $request) use ($purchase): MockResponse {
            $payload = json_decode((string) $request->createPsrRequest()->getBody(), true, flags: JSON_THROW_ON_ERROR);
            expect($payload['amount']['value'])->toBe('40.00');
            expect($payload['redirectUrl'])->toBe(route('checkout.return', [$purchase->checkout_id, $purchase]));
            expect($payload['webhookUrl'])->toBe(route('billing.mollie.webhook'));

            return hostedCharge('open');
        },
        GetPaymentRequest::class => new SequenceMockResponse(hostedCharge('open'), hostedCharge('paid'), hostedCharge('paid')),
    ], true);
    app()->instance(MollieApiClient::class, $client);

    $this->actingAs($buyer);
    $this->delete(route('checkout.cancel', [$purchase->checkout_id, $purchase]))
        ->assertConflict();
    foreach ([1, 2] as $attempt) {
        $this->post(route('checkout.begin', [$purchase->checkout_id, $purchase]), ['price' => '1.00'], ['X-Inertia' => 'true'])
            ->assertConflict()->assertHeader('X-Inertia-Location', 'https://www.mollie.com/checkout/hosted');
    }
    $this->assertDatabaseEmpty('access_grants');
    $this->get(route('checkout.return', [$purchase->checkout_id, $purchase]))
        ->assertRedirect(route('dashboard'));
    expect($purchase->refresh()->status)->toBe('paid');
    $this->post(route('billing.mollie.webhook'), ['id' => 'tr_hosted'])->assertOk();
    $this->post(route('checkout.begin', [$purchase->checkout_id, $purchase]))
        ->assertConflict();
    $this->assertDatabaseCount('payment_references', 1);
    $this->assertDatabaseCount('access_grants', 1);
    $client->assertSentCount(4);
});

it('blocks another one-time payment while the previous attempt is unresolved', function (string $status, ?string $url) {
    $buyer = User::factory()->create();
    $purchase = hostedPurchase($buyer, 'stamp_card');
    $purchase->payments()->create(['provider_resource_id' => 'tr_existing', 'status' => $status, 'checkout_url' => $url]);
    $client = MollieApiClient::fake([GetPaymentRequest::class => hostedCharge($status, 'tr_existing')], true);
    app()->instance(MollieApiClient::class, $client);

    $this->actingAs($buyer)
        ->post(route('checkout.begin', [$purchase->checkout_id, $purchase]))
        ->assertSessionHasErrors('payment');

    $this->assertDatabaseCount('payment_references', 1);
    $client->assertSentCount(1);
})->with([
    'authorized' => ['authorized', null],
    'pending' => ['pending', 'https://www.mollie.com/checkout/previous'],
    'missing link' => ['open', null],
    'insecure link' => ['open', 'http://www.mollie.com/checkout/previous'],
]);

it('replaces a closed one-time link after a missed webhook', function (string $status) {
    $buyer = User::factory()->create();
    $purchase = hostedPurchase($buyer, 'stamp_card');
    $previous = $purchase->payments()->create([
        'provider_resource_id' => 'tr_previous',
        'status' => 'open',
        'checkout_url' => 'https://www.mollie.com/checkout/previous',
    ]);
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => hostedCharge($status, 'tr_previous'),
        CreatePaymentRequest::class => hostedCharge('open'),
    ], true);
    app()->instance(MollieApiClient::class, $client);

    $this->actingAs($buyer)
        ->post(route('checkout.begin', [$purchase->checkout_id, $purchase]))
        ->assertRedirect('https://www.mollie.com/checkout/hosted');

    expect($previous->refresh()->status)->toBe($status);
    expect($purchase->payments()->count())->toBe(2);
    $this->assertDatabaseEmpty('access_grants');
    $client->assertSentCount(2);
})->with(['expired', 'failed', 'canceled']);

it('keeps the previous payment reserved when Mollie returns a different payment', function () {
    $buyer = User::factory()->create();
    $purchase = hostedPurchase($buyer, 'fixed');
    $purchase->payments()->create([
        'provider_resource_id' => 'tr_hosted',
        'status' => 'open',
        'checkout_url' => 'https://www.mollie.com/checkout/previous',
    ]);
    $client = MollieApiClient::fake([GetPaymentRequest::class => hostedCharge('expired', 'tr_other')], true);
    app()->instance(MollieApiClient::class, $client);

    $this->actingAs($buyer)
        ->post(route('checkout.begin', [$purchase->checkout_id, $purchase]))
        ->assertSessionHasErrors('payment');
    expect($purchase->payments()->sole()->status)->toBe('open');
    $client->assertSentCount(1);
});

it('confirms a missed one-time payment on retry and returns without another lookup', function () {
    $buyer = User::factory()->create();
    $purchase = hostedPurchase($buyer, 'fixed');
    $purchase->payments()->create(['provider_resource_id' => 'tr_hosted', 'status' => 'open']);
    $client = MollieApiClient::fake([GetPaymentRequest::class => hostedCharge('paid')], true);
    app()->instance(MollieApiClient::class, $client);

    $this->actingAs($buyer)
        ->post(route('checkout.begin', [$purchase->checkout_id, $purchase]))
        ->assertRedirect(route('checkout.return', [$purchase->checkout_id, $purchase]));
    $this->get(route('checkout.return', [$purchase->checkout_id, $purchase]))
        ->assertRedirect(route('dashboard'))
        ->assertInertiaFlash('toast.type', 'success');

    expect($purchase->refresh()->status)->toBe('paid');
    $this->assertDatabaseCount('access_grants', 1);
    $client->assertSentCount(1);
});

it('keeps an unverifiable link reserved and lets the webhook confirm the payment later', function () {
    $buyer = User::factory()->create();
    $purchase = hostedPurchase($buyer, 'fixed');
    $purchase->payments()->create([
        'provider_resource_id' => 'tr_hosted',
        'status' => 'open',
        'checkout_url' => 'https://www.mollie.com/checkout/previous',
    ]);
    $failure = MockResponse::error(Response::HTTP_BAD_GATEWAY, 'Bad Gateway', 'Internal provider detail');
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => new SequenceMockResponse($failure, $failure, hostedCharge('paid')),
    ], true);
    app()->instance(MollieApiClient::class, $client);

    $this->actingAs($buyer)
        ->post(route('checkout.begin', [$purchase->checkout_id, $purchase]))
        ->assertSessionHasErrors('payment');
    $this->get(route('checkout.return', [$purchase->checkout_id, $purchase]))
        ->assertRedirect(route('dashboard'))
        ->assertInertiaFlash('toast.type', 'info');
    expect($purchase->refresh()->status)->toBe('pending');
    expect($purchase->payments()->sole()->status)->toBe('open');
    $this->assertDatabaseEmpty('access_grants');

    $this->post(route('billing.mollie.webhook'), ['id' => 'tr_hosted'])->assertOk();
    expect($purchase->refresh()->status)->toBe('paid');
    $this->assertDatabaseCount('access_grants', 1);
});

it('retries creation with the same key without exposing provider errors', function (string $requestClass) {
    $buyer = User::factory()->create();
    $purchase = hostedPurchase($buyer, $requestClass === CreateCustomerRequest::class ? 'recurring' : 'fixed');
    $keys = [];
    $responses = [
        $requestClass => static function (PendingRequest $request) use (&$keys, $requestClass): MockResponse {
            $keys[] = $request->headers()->get('Idempotency-Key');
            if (count($keys) === 1) {
                return MockResponse::error(Response::HTTP_BAD_GATEWAY, 'Bad Gateway', 'Internal provider detail');
            }

            return $requestClass === CreateCustomerRequest::class
                ? MockResponse::created(['resource' => 'customer', 'id' => 'cst_hosted'])
                : hostedCharge('open');
        },
    ];
    $responses[CreatePaymentRequest::class] ??= hostedCharge('open');
    app()->instance(MollieApiClient::class, MollieApiClient::fake($responses, true));

    $this->actingAs($buyer)
        ->post(route('checkout.begin', [$purchase->checkout_id, $purchase]))
        ->assertSessionHasErrors(['payment' => 'Could not reach Mollie. Please try this checkout again later.']);
    expect($purchase->refresh()->status)->toBe('pending');
    $this->assertDatabaseEmpty('payment_references');
    $this->post(route('checkout.begin', [$purchase->checkout_id, $purchase]))
        ->assertRedirect('https://www.mollie.com/checkout/hosted');
    expect($keys[0])->not->toBeEmpty()->toBe($keys[1]);
    $this->assertDatabaseCount('payment_references', 1);
})->with([CreateCustomerRequest::class, CreatePaymentRequest::class]);

it('starts a first payment for the payer and cancels only after Mollie confirms', function () {
    $buyer = User::factory()->create();
    $purchase = hostedPurchase($buyer);
    $client = MollieApiClient::fake([
        CreateCustomerRequest::class => MockResponse::created(['resource' => 'customer', 'id' => 'cst_hosted']),
        CreatePaymentRequest::class => static function (PendingRequest $request): MockResponse {
            $payload = json_decode((string) $request->createPsrRequest()->getBody(), true, flags: JSON_THROW_ON_ERROR);
            expect($payload['sequenceType'])->toBe('first');
            expect($payload['customerId'])->toBe('cst_hosted');

            return hostedCharge('open');
        },
        GetPaymentRequest::class => hostedCharge('open'),
        CancelPaymentRequest::class => hostedCharge('canceled'),
    ], true);
    app()->instance(MollieApiClient::class, $client);

    $this->actingAs($buyer)
        ->post(route('checkout.begin', [$purchase->checkout_id, $purchase]))
        ->assertRedirect('https://www.mollie.com/checkout/hosted');
    $this->delete(route('checkout.cancel', [$purchase->checkout_id, $purchase]))
        ->assertRedirect(route('membership'));
    $this->post(route('checkout.begin', [$purchase->checkout_id, $purchase]))
        ->assertConflict();
    expect($purchase->refresh()->status)->toBe('canceled');
    expect($purchase->payments()->sole()->status)->toBe('canceled');
    $this->assertDatabaseEmpty('access_grants');
    $client->assertSentCount(4);
});

it('lets the buyer cancel before opening Mollie', function () {
    $buyer = User::factory()->create();
    $purchase = hostedPurchase($buyer);
    $client = MollieApiClient::fake();
    app()->instance(MollieApiClient::class, $client);

    $this->actingAs($buyer)
        ->delete(route('checkout.cancel', [$purchase->checkout_id, $purchase]))
        ->assertRedirect(route('membership'));
    expect($purchase->refresh()->status)->toBe('canceled');
    $client->assertSentCount(0);
});
