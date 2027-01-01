<?php

use App\Models\Billing\BillingCustomer;
use App\Models\Members\Person;
use App\Models\Memberships\Checkout;
use App\Models\Memberships\Plan;
use App\Models\Memberships\Purchase;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Mollie\Api\Fake\MockResponse;
use Mollie\Api\Http\PendingRequest;
use Mollie\Api\Http\Requests\CreatePaymentRequest;
use Mollie\Api\MollieApiClient;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->app->instance(MollieApiClient::class, MollieApiClient::fake());
    $this->buyer = User::factory()
        ->create();
    $this->children = Person::factory()
        ->count(4)
        ->create(['type' => 'child']);
    $this->buyer->person->children()
        ->attach($this->children);
    $this->plan = Plan::create([
        'name' => 'Junior',
        'kind' => 'recurring',
        'audience' => 'child',
        'active' => true,
        'price' => '40.00',
        'currency' => 'EUR',
        'billing_interval' => '1 month',
        'terms' => 'Monthly',
    ]);
    $page = $this->actingAs($this->buyer)
        ->get(route('checkout.create', ['plan_id' => $this->plan->id]))
        ->assertOk();
    $this->input = [
        'plan_id' => $this->plan->id,
        'checkout_token' => $page->inertiaProps('checkoutToken'),
        'terms_signature' => $page->inertiaProps('termsSignature'),
        'accepted_terms' => true,
        'children' => $this->children->take(2)
            ->map->only('id')
            ->all(),
    ];
});

it('requires a new review before creating purchases when the displayed agreement changes', function (array $change) {
    $this->plan->update($change);
    $this->post(route('checkout.store'), $this->input)
        ->assertSessionHasErrors('terms_signature');
    $this->assertDatabaseEmpty('checkouts');
    $this->assertDatabaseEmpty('purchases');

    $page = $this->get(route('checkout.create', ['plan_id' => $this->plan->id]));
    $this->input['terms_signature'] = $page->inertiaProps('termsSignature');
    $this->post(route('checkout.store'), [...$this->input, 'accepted_terms' => false])
        ->assertSessionHasErrors('accepted_terms');
    $this->post(route('checkout.store'), $this->input)
        ->assertSessionHasNoErrors();
    $this->assertDatabaseCount('purchases', 2);
})->with([
    [['price' => '50.00']],
    [['terms' => 'New terms']],
    [['billing_interval' => '2 months']],
    [['weekly_limit' => 3]],
]);

it('ignores a catalog description edit and rejects a different selection on replay', function () {
    $this->plan->update(['description' => 'New description']);
    $this->post(route('checkout.store'), $this->input)
        ->assertSessionHasNoErrors();
    $this->input['children'] = array_reverse($this->input['children']);
    $this->post(route('checkout.store'), $this->input)
        ->assertSessionHasErrors('plan_id');
    $this->assertDatabaseCount('checkouts', 1);
    $this->assertDatabaseCount('purchases', 2);
});

it('keeps resumed purchases in their original checkout and sends mixed submissions and retries to the dashboard', function () {
    $this->post(route('checkout.store'), $this->input)
        ->assertSessionHasNoErrors();
    $original = Checkout::sole();
    [$first, $second] = $original->purchases;
    $this->input['checkout_token'] = (string) Str::uuid();
    $this->input['children'][1] = ['id' => $this->children[2]->id];
    $this->post(route('checkout.store'), $this->input)->assertRedirect(route('dashboard'));
    $mixed = Checkout::where('checkout_token', $this->input['checkout_token'])
        ->sole();
    $third = Purchase::where('person_id', $this->children[2]->id)
        ->sole();
    $this->post(route('checkout.store'), $this->input)
        ->assertRedirect(route('dashboard'));
    expect($mixed->purchases->sole()->id)->toBe($third->id);
    expect($first->refresh()->checkout_id)->toBe($original->id);
    $this->post(route('checkout.begin', [$mixed, $first]))->assertNotFound();
    $this->assertDatabaseCount('purchases', 3);

    config(['mollie.key' => 'test_1234567890']);
    BillingCustomer::create(['payer_user_id' => $this->buyer->id, 'provider_customer_id' => 'cst_owner']);
    $this->app->instance(MollieApiClient::class, MollieApiClient::fake([
        CreatePaymentRequest::class => static function (PendingRequest $request) use ($original, $first): MockResponse {
            $payload = json_decode(
                (string) $request->createPsrRequest()
                    ->getBody(),
                true,
                flags: JSON_THROW_ON_ERROR,
            );
            expect($payload['redirectUrl'])->toBe(route('checkout.return', [$original->id, $first]));

            return MockResponse::created([
                'resource' => 'payment',
                'id' => 'tr_first',
                'status' => 'open',
                '_links' => ['checkout' => ['href' => 'https://www.mollie.com/checkout/first']],
            ]);
        },
    ]));
    $this->post(route('checkout.begin', [$original->id, $first]))
        ->assertRedirect('https://www.mollie.com/checkout/first');
    $first->update(['status' => 'paid']);
    $this->get(route('checkout.return', [$original->id, $first]))
        ->assertRedirect(route('checkout.pay', [$original, $second]));
});

it('keeps tabs independent after webhook confirmation and skips canceled siblings', function () {
    $this->post(route('checkout.store'), $this->input)
        ->assertSessionHasNoErrors();
    $original = Checkout::sole();
    [$first, $second] = $original->purchases;
    $this->input['checkout_token'] = (string) Str::uuid();
    $this->input['children'] = $this->children->slice(2)
        ->values()
        ->map->only('id')
        ->all();
    $this->post(route('checkout.store'), $this->input)
        ->assertSessionHasNoErrors();
    $first->update(['status' => 'paid']);
    $return = route('checkout.return', [$original->id, $first]);
    $this->get($return)
        ->assertRedirect(route('checkout.pay', [$original->id, $second]));
    $this->delete(route('checkout.cancel', [$second->checkout_id, $second]))
        ->assertRedirect();
    $this->get($return)
        ->assertRedirect(route('dashboard'));
    $this->assertDatabaseCount('purchases', 4);
});

it('rejects a purchase without a checkout before contacting Mollie', function () {
    $this->post(route('checkout.store'), $this->input)
        ->assertSessionHasNoErrors();
    $checkout = Checkout::sole();
    $purchase = $checkout->purchases->first();
    $purchase->update(['checkout_id' => null, 'checkout_position' => null]);

    $this->post(route('checkout.begin', [$checkout, $purchase]))->assertNotFound();
    $this->assertDatabaseEmpty('payment_references');
});

it('rejects another buyer’s checkout and unrelated purchases before contacting Mollie', function () {
    $this->post(route('checkout.store'), $this->input)
        ->assertSessionHasNoErrors();
    $group = Checkout::sole();
    $purchase = $group->purchases->first();
    $other = Checkout::create([
        'buyer_user_id' => User::factory()
            ->create()->id,
        'plan_id' => $this->plan->id,
        'checkout_token' => (string) Str::uuid(),
        'submission_signature' => str_repeat('a', 64),
    ]);
    $purchase->update(['checkout_id' => $other->id]);
    $this->get(route('checkout.pay', [$other->id, $purchase]))
        ->assertForbidden();
    $this->post(route('checkout.begin', [$other->id, $purchase]))
        ->assertForbidden();
    $this->get(route('checkout.return', [$other->id, $purchase]))
        ->assertForbidden();
    $this->delete(route('checkout.cancel', [$other->id, $purchase]))
        ->assertForbidden();
    $purchase->update(['checkout_id' => $group->id]);
    $other->update(['buyer_user_id' => $this->buyer->id]);
    $this->get(route('checkout.return', [$other->id, $purchase]))
        ->assertNotFound();
    $this->get(route('checkout.pay', [$other->id, $purchase]))
        ->assertNotFound();
    $this->post(route('checkout.begin', [$other->id, $purchase]))
        ->assertNotFound();
    $this->delete(route('checkout.cancel', [$other->id, $purchase]))
        ->assertNotFound();
    $this->get("/checkout/purchases/{$purchase->id}/pay")
        ->assertNotFound();
    $this->post("/checkout/purchases/{$purchase->id}/pay")
        ->assertNotFound();
    $this->delete("/checkout/purchases/{$purchase->id}/pay")
        ->assertNotFound();
    $this->get("/checkout/purchases/{$purchase->id}/return")
        ->assertNotFound();
    expect($purchase->refresh()->status)->toBe('pending');
});
