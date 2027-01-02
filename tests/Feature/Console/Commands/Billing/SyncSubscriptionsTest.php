<?php

use App\Models\Billing\BillingCustomer;
use App\Models\Billing\BillingSubscription;
use App\Models\Memberships\Plan;
use App\Models\Memberships\Purchase;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Mollie\Api\Fake\MockResponse;
use Mollie\Api\Http\PendingRequest;
use Mollie\Api\Http\Requests\GetPaginatedSubscriptionPaymentsRequest;
use Mollie\Api\Http\Requests\GetPaymentRequest;
use Mollie\Api\Http\Requests\GetSubscriptionRequest;
use Mollie\Api\MollieApiClient;
use Mollie\Api\Resources\PaymentCollection;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

beforeEach(function (): void {
    config(['mollie.key' => 'live_1234567890']);
});

it('checks first payments and renewals without granting access or duplicating payment history', function () {
    config(['features.migration_mode' => true]);
    $subscription = subscriptionForWordPressSync();
    $subscription->purchase->payments()->create([
        'provider' => 'mollie',
        'resource_type' => 'payment',
        'provider_resource_id' => 'tr_first',
        'billing_subscription_id' => $subscription->id,
        'status' => 'paid',
    ]);
    $payment = [
        'resource' => 'payment',
        'mode' => 'live',
        'status' => 'paid',
        'customerId' => 'cst_imported',
        'amount' => ['currency' => 'EUR', 'value' => '40.00'],
        'createdAt' => '2026-03-01T10:00:00Z',
        'paidAt' => '2026-03-01T10:01:00Z',
    ];
    $client = MollieApiClient::fake([
        GetSubscriptionRequest::class => mollieSubscriptionForWordPressSync(),
        GetPaginatedSubscriptionPaymentsRequest::class => fn () => MockResponse::list(PaymentCollection::class)
            ->add([...$payment, 'id' => 'tr_renewal', 'subscriptionId' => 'sub_imported'])
            ->create(),
        GetPaymentRequest::class => fn () => MockResponse::ok([
            ...$payment,
            'id' => 'tr_first',
            'sequenceType' => 'first',
            'amountChargedBack' => $payment['amount'],
        ]),
    ], retainRequests: true);
    $this->app->instance(MollieApiClient::class, $client);
    $options = ['--origin' => 'wordpress'];
    $this->artisan('billing:sync-subscriptions', $options)->assertSuccessful();
    $this->assertDatabaseCount('payment_references', 1);
    $this->assertDatabaseEmpty('access_grants');
    foreach ([1, 2] as $attempt) {
        $this->artisan('billing:sync-subscriptions', [...$options, '--apply' => true])->assertSuccessful();
        $this->assertDatabaseCount('payment_references', 2);
        $this->assertDatabaseCount('access_grants', 2);
    }
    $this->assertDatabaseHas('payment_references', ['provider_resource_id' => 'tr_first', 'status' => 'charged_back']);
    $this->assertDatabaseHas('access_grants', ['access_hold' => 'charged_back']);
    $this->assertDatabaseHas('access_grants', ['access_hold' => 'pending_verification']);
    expect($subscription->fresh()->billing_owner)->toBe('wordpress');
    $client->assertSentCount(9);
});

it('rejects a renewal for another customer before updating local billing', function () {
    config(['features.migration_mode' => true]);
    $subscription = subscriptionForWordPressSync();
    $client = MollieApiClient::fake([
        GetSubscriptionRequest::class => mollieSubscriptionForWordPressSync(),
        GetPaginatedSubscriptionPaymentsRequest::class => MockResponse::list(PaymentCollection::class)->add([
            'resource' => 'payment',
            'id' => 'tr_wrong',
            'mode' => 'live',
            'customerId' => 'cst_wrong',
            'subscriptionId' => 'sub_imported',
        ])->create(),
    ]);
    $this->app->instance(MollieApiClient::class, $client);
    $this->artisan('billing:sync-subscriptions', ['--origin' => 'wordpress', '--apply' => true])->assertFailed();
    expect($subscription->fresh()->provider_synced_at)->toBeNull();
    $this->assertDatabaseEmpty('payment_references');
});

it('flags multiple verified active subscriptions for one member without saving preview results', function () {
    $first = subscriptionForWordPressSync('sub_first');
    $second = subscriptionForWordPressSync('sub_second');
    $second->purchase->update(['person_id' => $first->purchase->person_id]);
    $client = MollieApiClient::fake([
        GetSubscriptionRequest::class => function (PendingRequest $request): MockResponse {
            [, $customer, , $id] = explode('/', $request->getRequest()->resolveResourcePath());

            return mollieSubscriptionForWordPressSync(true, [
                'id' => $id,
                'customerId' => $customer,
                'status' => 'active',
            ]);
        },
    ], retainRequests: true);
    $this->app->instance(MollieApiClient::class, $client);
    $this->artisan('billing:sync-subscriptions', ['--origin' => 'wordpress'])
        ->expectsOutputToContain('Verified Mollie status: active — 2.')
        ->expectsOutputToContain('Review multiple active subscriptions for one member')
        ->assertFailed();
    $client->assertSentCount(2);
    expect(BillingSubscription::query()->whereNotNull('provider_synced_at')->count())->toBe(0);
    $this->assertDatabaseEmpty('access_grants');
});

it('previews changes for the selected Mollie subscription without saving them', function () {
    $subscription = subscriptionForWordPressSync();
    subscriptionForWordPressSync('sub_other');
    $client = MollieApiClient::fake([
        GetSubscriptionRequest::class => function (PendingRequest $request): MockResponse {
            expect($request->getRequest()->resolveResourcePath())
                ->toBe('customers/cst_imported/subscriptions/sub_imported');

            return mollieSubscriptionForWordPressSync();
        },
    ]);
    $this->app->instance(MollieApiClient::class, $client);

    $this->artisan('billing:sync-subscriptions', ['--subscription' => 'sub_imported'])
        ->expectsOutputToContain('imported purchase: EUR 40.00, 1 month')
        ->expectsOutputToContain('provider_amount: not recorded -> 45.00')
        ->expectsOutputToContain('Preview (no changes saved): 1 would update, 0 unchanged, 0 need review.')
        ->assertSuccessful();

    $this->assertDatabaseHas('billing_subscriptions', [
        'id' => $subscription->id,
        'status' => 'active',
        'provider_amount' => null,
        'provider_synced_at' => null,
    ]);
    $client->assertSentCount(1);
});

it('saves verified renewal details without changing the original purchase or creating access', function () {
    $this->freezeTime();
    $subscription = subscriptionForWordPressSync();
    $native = subscriptionForWordPressSync('sub_native', 'laravel');
    $client = MollieApiClient::fake([GetSubscriptionRequest::class => mollieSubscriptionForWordPressSync()]);
    $this->app->instance(MollieApiClient::class, $client);

    $this->artisan('billing:sync-subscriptions', ['--origin' => 'wordpress', '--apply' => true])
        ->expectsOutputToContain('1 updated, 0 unchanged, 0 need review.')
        ->assertSuccessful();

    $saved = $subscription->refresh();
    expect($saved->status)->toBe('suspended')
        ->and($saved->provider_amount)->toBe('45.00')
        ->and($saved->provider_currency)->toBe('EUR')
        ->and($saved->provider_interval)->toBe('1 months')
        ->and($saved->provider_next_payment_date?->toDateString())->toBe('2027-01-15')
        ->and($saved->provider_synced_at?->toDateTimeString())->toBe(now()->toDateTimeString());
    $this->assertDatabaseHas('purchases', [
        'id' => $subscription->purchase_id,
        'price' => '40.00',
        'billing_interval' => '1 month',
        'billing_origin' => 'wordpress',
    ]);
    $this->assertDatabaseHas('billing_subscriptions', ['id' => $native->id, 'provider_synced_at' => null]);
    $this->assertDatabaseEmpty('payment_references');
    $this->assertDatabaseEmpty('access_grants');
    $client->assertSentCount(1);
});

it('clears the next charge date when Mollie reports a canceled subscription without one', function () {
    $subscription = subscriptionForWordPressSync();
    $subscription->update(['provider_next_payment_date' => '2027-01-15', 'provider_synced_at' => now()->subDay()]);
    $client = MollieApiClient::fake([
        GetSubscriptionRequest::class => mollieSubscriptionForWordPressSync(false, ['status' => 'canceled']),
    ]);
    $this->app->instance(MollieApiClient::class, $client);

    $this->artisan('billing:sync-subscriptions', ['--apply' => true])->assertSuccessful();

    $this->assertDatabaseHas('billing_subscriptions', [
        'id' => $subscription->id, 'status' => 'canceled', 'provider_next_payment_date' => null,
    ]);
    $client->assertSentCount(1);
});

it('refreshes the verification timestamp when the Mollie subscription details have not changed', function () {
    $this->freezeTime();
    $subscription = subscriptionForWordPressSync();
    $subscription->update([
        'status' => 'suspended',
        'provider_amount' => '45.00',
        'provider_currency' => 'EUR',
        'provider_interval' => '1 months',
        'provider_next_payment_date' => '2027-01-15',
        'provider_synced_at' => now()->subDay(),
    ]);
    $client = MollieApiClient::fake([GetSubscriptionRequest::class => mollieSubscriptionForWordPressSync()]);
    $this->app->instance(MollieApiClient::class, $client);

    $this->artisan('billing:sync-subscriptions', ['--apply' => true])
        ->expectsOutputToContain('0 updated, 1 unchanged, 0 need review.')
        ->assertSuccessful();

    $this->assertDatabaseHas('billing_subscriptions', [
        'id' => $subscription->id, 'provider_synced_at' => now()->toDateTimeString(),
    ]);
    $client->assertSentCount(1);
});

it('keeps a subscription update made while the Mollie request was in flight', function () {
    $subscription = subscriptionForWordPressSync();
    $client = MollieApiClient::fake([
        GetSubscriptionRequest::class => function () use ($subscription): MockResponse {
            $subscription->update(['status' => 'canceled', 'provider_synced_at' => now()]);

            return mollieSubscriptionForWordPressSync();
        },
    ]);
    $this->app->instance(MollieApiClient::class, $client);

    $this->artisan('billing:sync-subscriptions', ['--apply' => true])
        ->expectsOutputToContain('local subscription details changed during the lookup')
        ->assertFailed();

    $this->assertDatabaseHas('billing_subscriptions', [
        'id' => $subscription->id, 'status' => 'canceled', 'provider_amount' => null,
    ]);
    $client->assertSentCount(1);
});

it('reports a subscription for review without saving an unverified response', function (array $invalidValues) {
    $subscription = subscriptionForWordPressSync();
    $client = MollieApiClient::fake([
        GetSubscriptionRequest::class => mollieSubscriptionForWordPressSync(true, $invalidValues),
    ]);
    $this->app->instance(MollieApiClient::class, $client);

    $this->artisan('billing:sync-subscriptions', ['--apply' => true])
        ->expectsOutputToContain('Review sub_imported:')
        ->expectsOutputToContain('1 need review.')
        ->assertFailed();

    $this->assertDatabaseHas('billing_subscriptions', [
        'id' => $subscription->id,
        'status' => 'active',
        'provider_amount' => null,
        'provider_synced_at' => null,
    ]);
    $client->assertSentCount(1);
})->with([
    'test-mode subscription' => [['mode' => 'test']],
    'different customer' => [['customerId' => 'cst_other']],
    'different subscription' => [['id' => 'sub_other']],
    'invalid amount' => [['amount' => ['currency' => 'EUR', 'value' => 'invalid']]],
]);

it('reports a missing local reference or a Mollie 404 without marking either subscription canceled', function () {
    $unlinked = subscriptionForWordPressSync(null);
    $missing = subscriptionForWordPressSync();
    $client = MollieApiClient::fake([GetSubscriptionRequest::class => MockResponse::notFound()]);
    $this->app->instance(MollieApiClient::class, $client);

    $this->artisan('billing:sync-subscriptions', ['--apply' => true])
        ->expectsOutputToContain("Review {$unlinked->id}: missing or inconsistent Mollie references or payer.")
        ->expectsOutputToContain('Review sub_imported: Mollie returned HTTP 404.')
        ->expectsOutputToContain('2 need review.')
        ->assertFailed();

    $this->assertDatabaseHas('billing_subscriptions', ['id' => $unlinked->id, 'status' => 'active', 'provider_synced_at' => null]);
    $this->assertDatabaseHas('billing_subscriptions', ['id' => $missing->id, 'status' => 'active', 'provider_synced_at' => null]);
    $client->assertSentCount(1);
});

it('rejects a test credential before contacting Mollie about a live import', function () {
    config(['mollie.key' => 'test_1234567890']);
    $client = MollieApiClient::fake();
    $this->app->instance(MollieApiClient::class, $client);

    $this->artisan('billing:sync-subscriptions', ['--origin' => 'wordpress'])
        ->expectsOutputToContain('A live Mollie credential is required')
        ->assertFailed();

    $client->assertSentCount(0);
});

it('previews both origins without prompting when no filters are given', function () {
    subscriptionForWordPressSync();
    $native = subscriptionForWordPressSync('sub_native', 'laravel');
    $client = MollieApiClient::fake([
        GetSubscriptionRequest::class => fn (PendingRequest $request) => str_ends_with($request->getRequest()->resolveResourcePath(), '/sub_native')
            ? mollieSubscriptionForWordPressSync(true, [
                'id' => 'sub_native', 'customerId' => 'cst_native', 'metadata' => ['purchase_id' => $native->purchase_id],
            ])
            : mollieSubscriptionForWordPressSync(),
    ], retainRequests: true);
    $this->app->instance(MollieApiClient::class, $client);

    $this->artisan('billing:sync-subscriptions')
        ->expectsOutputToContain('2 would update, 0 unchanged, 0 need review.')
        ->assertSuccessful();
    $client->assertSentCount(2);
    expect($native->refresh()->provider_synced_at)->toBeNull();
});

it('prompts only for requested filters and searches buyers by name or email', function (string $term) {
    $subscription = subscriptionForWordPressSync();
    $buyer = $subscription->purchase->buyer;
    $buyer->update(['email' => 'alex.buyer@example.test']);
    $buyer->person->update(['first_name' => 'Alex', 'last_name' => 'Testbuyer']);
    subscriptionForWordPressSync('sub_other');
    $client = MollieApiClient::fake([GetSubscriptionRequest::class => mollieSubscriptionForWordPressSync()]);
    $this->app->instance(MollieApiClient::class, $client);

    $this->artisan('billing:sync-subscriptions', ['--origin' => '', '--user' => null])
        ->expectsChoice('Billing origin', 'wordpress', ['wordpress' => 'WordPress', 'laravel' => 'Laravel'])
        ->expectsSearch('Search buyers by email or name', $buyer->id, $term, [
            $buyer->id => 'Alex Testbuyer (alex.buyer@example.test)',
        ])
        ->assertSuccessful();
    $client->assertSentCount(1);
})->with(['alex testb', 'alex.buyer@']);

it('lets the operator disambiguate a name without prompting for an omitted origin', function () {
    $first = subscriptionForWordPressSync()->purchase->buyer;
    $second = subscriptionForWordPressSync('sub_other')->purchase->buyer;
    foreach ([$first, $second] as $index => $buyer) {
        $buyer->update(['email' => "buyer{$index}@example.test"]);
        $buyer->person->update(['first_name' => 'Alex', 'last_name' => 'Namesake']);
    }
    $client = MollieApiClient::fake([GetSubscriptionRequest::class => mollieSubscriptionForWordPressSync()]);
    $this->app->instance(MollieApiClient::class, $client);

    $this->artisan('billing:sync-subscriptions', ['--user' => 'Alex Namesake'])
        ->expectsChoice('Choose a buyer', $first->id, [
            $first->id => 'Alex Namesake (buyer0@example.test)',
            $second->id => 'Alex Namesake (buyer1@example.test)',
        ])->assertSuccessful();
    $client->assertSentCount(1);
});

it('syncs only the selected Laravel buyer in test mode and skips live imports', function () {
    config(['mollie.key' => 'test_1234567890']);
    subscriptionForWordPressSync();
    $native = subscriptionForWordPressSync('sub_native', 'laravel');
    subscriptionForWordPressSync('sub_other', 'laravel');
    $client = MollieApiClient::fake([
        GetSubscriptionRequest::class => mollieSubscriptionForWordPressSync(true, [
            'mode' => 'test', 'id' => 'sub_native', 'customerId' => 'cst_native',
            'metadata' => ['purchase_id' => $native->purchase_id],
        ]),
    ]);
    $this->app->instance(MollieApiClient::class, $client);

    $this->artisan('billing:sync-subscriptions', ['--user' => $native->purchase->buyer->email, '--apply' => true])
        ->expectsOutputToContain('Test mode: skipping live WordPress imports.')
        ->assertSuccessful();
    expect($native->refresh()->provider_next_payment_date->toDateString())->toBe('2027-01-15');
    $client->assertSentCount(1);
});

it('rejects a mismatched Laravel subscription before saving', function (string $mode, bool $matchesPurchase) {
    $native = subscriptionForWordPressSync('sub_native', 'laravel');
    $client = MollieApiClient::fake([
        GetSubscriptionRequest::class => mollieSubscriptionForWordPressSync(true, [
            'mode' => $mode, 'id' => 'sub_native', 'customerId' => 'cst_native',
            'metadata' => ['purchase_id' => $matchesPurchase ? $native->purchase_id : 'other'],
        ]),
    ]);
    $this->app->instance(MollieApiClient::class, $client);

    $this->artisan('billing:sync-subscriptions', ['--origin' => 'laravel', '--apply' => true])
        ->expectsOutputToContain('1 need review.')->assertFailed();
    expect($native->refresh()->provider_synced_at)->toBeNull();
})->with([['live', false], ['test', true]]);

it('never broadens an invalid or ambiguous filter to all subscriptions', function (array $options) {
    foreach (['sub_first', 'sub_second'] as $id) {
        subscriptionForWordPressSync($id)->purchase->buyer->person->update(['last_name' => 'SharedSurname']);
    }
    $client = MollieApiClient::fake();
    $this->app->instance(MollieApiClient::class, $client);

    $this->artisan('billing:sync-subscriptions', $options + ['--no-interaction' => true, '--apply' => true])
        ->assertFailed();
    $client->assertSentCount(0);
})->with([
    [['--user' => 'SharedSurname']],
    [['--user' => 'missing@example.test']],
    [['--user' => '']],
    [['--origin' => null]],
    [['--origin' => 'unexpected']],
    [['--subscription' => '']],
]);

function subscriptionForWordPressSync(?string $reference = 'sub_imported', string $owner = 'wordpress'): BillingSubscription
{
    $buyer = User::factory()->create();
    $plan = Plan::query()->create([
        'name' => 'Monthly membership',
        'audience' => 'adult',
        'kind' => 'recurring',
        'price' => '40.00',
        'currency' => 'EUR',
        'billing_interval' => '1 month',
    ]);
    $purchase = Purchase::query()->create([
        'buyer_user_id' => $buyer->id,
        'person_id' => $buyer->person_id,
        'plan_id' => $plan->id,
        'checkout_token' => 'wordpress-registration-' . ($reference ?? 'unlinked'),
        'plan_name' => $plan->name,
        'kind' => 'recurring',
        'price' => '40.00',
        'currency' => 'EUR',
        'billing_interval' => '1 month',
        'billing_origin' => $owner,
        'status' => 'paid',
    ]);
    $suffix = str($reference ?? 'sub_unlinked')->after('sub_');
    $customer = BillingCustomer::query()->create([
        'payer_user_id' => $buyer->id, 'provider_customer_id' => 'cst_' . $suffix, 'billing_origin' => $owner,
    ]);

    return $purchase->subscription()->create([
        'billing_customer_id' => $customer->id,
        'provider_subscription_id' => $reference,
        'status' => 'active',
        'billing_origin' => $owner,
        'billing_owner' => $owner,
    ]);
}

/**
 * @param array<string, mixed> $overrides
 */
function mollieSubscriptionForWordPressSync(bool $hasNextDate = true, array $overrides = []): MockResponse
{
    return MockResponse::ok([
        'resource' => 'subscription',
        'id' => 'sub_imported',
        'customerId' => 'cst_imported',
        'mode' => 'live',
        'status' => 'suspended',
        'amount' => ['currency' => 'EUR', 'value' => '45.00'],
        'interval' => '1 months',
        ...($hasNextDate ? ['nextPaymentDate' => '2027-01-15'] : []),
        ...$overrides,
    ]);
}
