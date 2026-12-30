<?php

use App\Enums\Billing\WebhookStatus;
use App\Events\Billing\MolliePaymentWebhookReceived;
use App\Listeners\Billing\ReconcileMolliePayment;
use App\Models\Billing\BillingCustomer;
use App\Models\Billing\BillingSubscription;
use App\Models\Billing\PaymentReference;
use App\Models\Members\AccessGrant;
use App\Models\Memberships\Plan;
use App\Models\Memberships\Purchase;
use App\Models\User;
use App\Services\Billing\MollieCheckoutService;
use App\Services\Billing\MollieSubscriptionService;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\Response;
use Illuminate\Queue\Jobs\FakeJob;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mollie\Api\Exceptions\RequestTimeoutException;
use Mollie\Api\Fake\MockResponse;
use Mollie\Api\Fake\SequenceMockResponse;
use Mollie\Api\Http\LinearRetryStrategy;
use Mollie\Api\Http\PendingRequest;
use Mollie\Api\Http\Requests\CreateSubscriptionRequest;
use Mollie\Api\Http\Requests\GetPaginatedSubscriptionsRequest;
use Mollie\Api\Http\Requests\GetPaymentRequest;
use Mollie\Api\MollieApiClient;
use Mollie\Api\Resources\SubscriptionCollection;
use Tests\TestCase;

$sharedDatabase = in_array(getenv('DB_CONNECTION'), ['mysql', 'mariadb'], true);
uses(TestCase::class, $sharedDatabase ? DatabaseTruncation::class : RefreshDatabase::class);

if ($sharedDatabase) {
    afterEach(function (): void {
        RefreshDatabaseState::$migrated = false;
    });
}

beforeEach(function (): void {
    Carbon::setTestNow('2027-01-15 12:00:00');
    config(['mollie.key' => 'test_1234567890']);
});

/**
 * @return array<string, mixed>
 */
function recurringPurchaseDetails(): array
{
    $user = User::factory()
        ->create();
    $plan = Plan::create([
        'name' => 'Monthly',
        'kind' => 'recurring',
        'audience' => 'adult',
        'price' => '20.00',
        'currency' => 'EUR',
        'billing_interval' => '1 month',
    ]);
    $purchase = Purchase::create([
        'buyer_user_id' => $user->id,
        'person_id' => $user->person_id,
        'plan_id' => $plan->id,
        'checkout_token' => (string) Str::uuid(),
        'plan_name' => $plan->name,
        'kind' => 'recurring',
        'price' => '20.00',
        'currency' => 'EUR',
        'billing_interval' => '1 month',
    ]);
    BillingCustomer::create(['payer_user_id' => $user->id, 'provider_customer_id' => 'cst_test']);
    $purchase->payments()
        ->create(['provider_resource_id' => 'tr_setup']);

    return [
        'resource' => 'subscription',
        'id' => 'sub_original',
        'status' => 'active',
        'customerId' => 'cst_test',
        'amount' => ['currency' => 'EUR', 'value' => '20.00'],
        'interval' => '1 month',
        'startDate' => '2027-02-15',
        'metadata' => ['purchase_id' => $purchase->id],
    ];
}

function verifiedFirstCharge(string $currency = 'EUR', string $customerId = 'cst_test'): MockResponse
{
    return MockResponse::ok([
        'resource' => 'payment',
        'id' => 'tr_setup',
        'status' => 'paid',
        'paidAt' => '2027-01-15T12:00:00Z',
        'customerId' => $customerId,
        'amount' => ['currency' => $currency, 'value' => '20.00'],
    ]);
}

it('commits access and excludes a second worker while Mollie is processing creation', function () {
    $remote = recurringPurchaseDetails();
    $database = DB::connection()
        ->getDatabaseName();
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => verifiedFirstCharge(),
        CreateSubscriptionRequest::class => static function () use ($remote, $database): MockResponse {
            $results = Concurrency::driver('process')
                ->run([competingSubscriptionWorker($database)], 20);
            expect($results)->toBe([[false, 1, 1]]);

            return MockResponse::created($remote);
        },
    ]);
    app()->instance(MollieApiClient::class, $client);
    expect(app(MollieCheckoutService::class)->sync('tr_setup')->status)->toBe(WebhookStatus::Verified);
    expect(BillingSubscription::query()->sole()->provider_subscription_id)->toBe('sub_original');
    $client->assertSentCount(2);
})->skip(!$sharedDatabase, 'Requires committed fixtures visible to a second worker.');

function competingSubscriptionWorker(string $database): Closure
{
    return static function () use ($database): array {
        if (!app()->environment('testing') || DB::connection()->getDatabaseName() !== $database) {
            throw new RuntimeException('Unexpected worker database.');
        }

        Carbon::setTestNow('2027-01-15 12:00:00');
        app()->instance(MollieApiClient::class, MollieApiClient::fake([]));
        $attempt = BillingSubscription::query()
            ->sole();
        $finished = app(MollieSubscriptionService::class)
            ->ensureCreated($attempt->id, null);

        return [$finished, AccessGrant::query()->count(), $attempt->creation_attempts];
    };
}

it('recovers a remote success after a failed local write outside the idempotency window', function () {
    $remote = recurringPurchaseDetails();
    $created = [];
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => verifiedFirstCharge(),
        CreateSubscriptionRequest::class => function () use (&$created, $remote): MockResponse {
            $created[] = $remote;
            expect(AccessGrant::query()->count())->toBe(1);
            $attempt = BillingSubscription::query()
                ->sole();
            expect($attempt->creation_status?->value)->toBe('creating');
            expect($attempt->creation_attempts)->toBe(1);

            $failOnce = true;
            DB::connection()->beforeExecuting(function (string $sql, array $bindings) use (&$failOnce): void {
                if ($failOnce && in_array('sub_original', $bindings, true)) {
                    $failOnce = false;

                    throw new RuntimeException('Link write failed.');
                }
            });

            return MockResponse::created($remote);
        },
        GetPaginatedSubscriptionsRequest::class => static function () use (&$created): MockResponse {
            return MockResponse::list(SubscriptionCollection::class)
                ->addMany($created)
                ->create();
        },
    ], true);
    app()->instance(MollieApiClient::class, $client);
    $checkout = app(MollieCheckoutService::class);
    expect(fn () => $checkout->sync('tr_setup'))->toThrow(RuntimeException::class, 'Link write failed.');
    Carbon::setTestNow(now()->addHours(2));
    $checkout->sync('tr_setup');
    $checkout->sync('tr_setup');

    expect($created)->toHaveCount(1);
    $linked = BillingSubscription::query()
        ->sole();
    expect($linked->provider_subscription_id)->toBe('sub_original');
    expect($linked->creation_status?->value)->toBe('completed');
    expect($linked->creation_attempts)->toBe(1);
    expect($linked->next_retry_at)->toBeNull();
    expect($linked->errors)->toBeNull();
    expect(AccessGrant::query()->count())->toBe(1);
});

function queuedFirstCharge(): MolliePaymentWebhookReceived
{
    Queue::fake();
    test()->post(route('billing.mollie.webhook'), ['id' => 'tr_setup'])
        ->assertOk();

    return Queue::pushed(CallQueuedListener::class)
        ->sole()->data[0];
}

it('retains paid access and stops unsafe retries after a timeout', function (string $reason) {
    $remote = recurringPurchaseDetails();
    $matches = match ($reason) {
        'multiple_matches' => [$remote, [...$remote, 'id' => 'sub_other']],
        'subscription_mismatch' => [[...$remote, 'customerId' => 'cst_wrong']],
        default => [],
    };
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => verifiedFirstCharge(),
        CreateSubscriptionRequest::class => static function (PendingRequest $request): never {
            throw new RequestTimeoutException($request);
        },
        GetPaginatedSubscriptionsRequest::class => MockResponse::list(SubscriptionCollection::class)
            ->addMany($matches)
            ->create(),
    ], true);
    app()->instance(MollieApiClient::class, $client);
    $client->setRetryStrategy(new LinearRetryStrategy(0));
    $listener = app(ReconcileMolliePayment::class);
    $event = queuedFirstCharge();
    expect(fn () => $listener->handle($event))->toThrow(RuntimeException::class, 'Mollie subscription setup is still pending.');
    $attempt = BillingSubscription::query()
        ->sole();
    expect($attempt->creation_status?->value)->toBe('reconciling');
    expect($attempt->errors)->toBe([[
        'attempt' => 1,
        'attempted_at' => '2027-01-15T12:00:00Z',
        'operation' => 'create',
        'reason' => 'creation_uncertain',
    ]]);
    $first = $attempt->errors[0];
    Carbon::setTestNow(now()->addHours(2));
    $listener->handle($event);
    $listener->handle($event);
    $attempt->refresh();
    expect($attempt->creation_status?->value)->toBe('requires_review');
    expect($attempt->errors)->toBe([$first, [
        'attempt' => 2,
        'attempted_at' => '2027-01-15T14:00:00Z',
        'operation' => 'reconcile',
        'reason' => $reason,
    ]]);
    expect($attempt->creation_attempts)->toBe(1);
    expect($attempt->next_retry_at)->toBeNull();
    expect($attempt->provider_subscription_id)->toBeNull();
    expect(AccessGrant::query()->count())->toBe(1);
})->with(['multiple_matches', 'subscription_mismatch', 'no_match_after_replay_window']);

it('waits for a successful empty lookup and reuses the original key and date within the window', function () {
    $remote = recurringPurchaseDetails();
    $this->travelTo(Carbon::parse('2027-01-15 23:30:00 UTC'));
    $remote['startDate'] = '2027-02-16';
    $keys = [];
    $post = static function (PendingRequest $request) use (&$keys, $remote): MockResponse {
        $http = $request->createPsrRequest();
        $keys[] = $http->getHeaderLine('Idempotency-Key');
        $payload = json_decode((string) $http->getBody(), true, flags: JSON_THROW_ON_ERROR);
        expect($payload['startDate'])->toBe($remote['startDate']);
        expect($payload['metadata'])->toBe($remote['metadata']);
        if (count($keys) === 1) {
            throw new RequestTimeoutException($request);
        }

        return MockResponse::created($remote);
    };
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => verifiedFirstCharge(),
        CreateSubscriptionRequest::class => $post,
        GetPaginatedSubscriptionsRequest::class => new SequenceMockResponse(
            MockResponse::notFound(),
            MockResponse::list(SubscriptionCollection::class)->create(),
        ),
    ], true);
    $client->setRetryStrategy(new LinearRetryStrategy(0));
    app()->instance(MollieApiClient::class, $client);
    $checkout = app(MollieCheckoutService::class);
    expect($checkout->sync('tr_setup')->status)->toBe(WebhookStatus::Retrying);
    Carbon::setTestNow(now()->addSeconds(15));
    expect($checkout->sync('tr_setup')->status)->toBe(WebhookStatus::Retrying);
    $subscription = BillingSubscription::query()->sole();
    $errors = $subscription->errors;
    expect($errors[1])->toBe([
        'attempt' => 2,
        'attempted_at' => '2027-01-15T23:30:15Z',
        'operation' => 'reconcile',
        'reason' => 'lookup_failed',
        'http_status' => Response::HTTP_NOT_FOUND,
    ]);
    expect($keys)->toHaveCount(1);
    Carbon::setTestNow(now()->addMinute());
    expect($checkout->sync('tr_setup')->status)->toBe(WebhookStatus::Duplicate);
    $key = 'gym-subscription-' . $remote['metadata']['purchase_id'];
    expect($keys)->toBe([$key, $key]);
    $subscription->refresh();
    expect($subscription->provider_subscription_id)->toBe('sub_original');
    expect($subscription->errors)->toBe($errors);
    expect($subscription->toArray())->not->toHaveKey('errors');
    expect(AccessGrant::query()->sole()->ends_at?->toDateTimeString())->toBe('2027-02-15 23:00:00');
});

it('preserves every failure across repeated confirmations without counting lookups as creation requests', function () {
    recurringPurchaseDetails();
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => verifiedFirstCharge(),
        CreateSubscriptionRequest::class => static fn (PendingRequest $request) => throw new RequestTimeoutException($request),
        GetPaginatedSubscriptionsRequest::class => MockResponse::notFound(),
    ], true);
    $client->setRetryStrategy(new LinearRetryStrategy(0));
    app()->instance(MollieApiClient::class, $client);
    $checkout = app(MollieCheckoutService::class);
    for ($i = 0; $i < 22; $i++) {
        $checkout->sync('tr_setup');
        Carbon::setTestNow(now()->addSeconds(15));
    }

    $subscription = BillingSubscription::query()->sole();
    expect(array_column($subscription->errors, 'attempt'))->toBe(range(1, 22));
    expect($subscription->errors[0]['reason'])->toBe('creation_uncertain');
    expect($subscription->errors[21]['reason'])->toBe('lookup_failed');
    expect($subscription->creation_attempts)->toBe(1);
});

it('keeps the first period when Mollie rejects creation and suppresses further posts', function () {
    recurringPurchaseDetails();
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => verifiedFirstCharge(),
        CreateSubscriptionRequest::class => MockResponse::unprocessableEntity('Sensitive provider message'),
    ], true);
    app()->instance(MollieApiClient::class, $client);
    $checkout = app(MollieCheckoutService::class);
    $checkout->sync('tr_setup');
    $checkout->sync('tr_setup');
    $attempt = BillingSubscription::query()
        ->sole();
    expect($attempt->creation_status?->value)->toBe('failed');
    expect($attempt->errors)->toBe([[
        'attempt' => 1,
        'attempted_at' => '2027-01-15T12:00:00Z',
        'operation' => 'create',
        'reason' => 'creation_rejected',
        'http_status' => Response::HTTP_UNPROCESSABLE_ENTITY,
    ]]);
    expect($attempt->next_retry_at)->toBeNull();
    expect(AccessGrant::query()->count())->toBe(1);
    $client->assertSentCount(3);
});

it('leaves externally managed subscriptions untouched', function () {
    $remote = recurringPurchaseDetails();
    $subscription = BillingSubscription::create([
        'purchase_id' => $remote['metadata']['purchase_id'],
        'billing_customer_id' => BillingCustomer::query()->sole()->id,
        'billing_owner' => 'wordpress',
        'creation_status' => 'pending',
    ]);
    app()->instance(MollieApiClient::class, MollieApiClient::fake([]));
    app(MollieSubscriptionService::class)->ensureCreated($subscription->id, null);
    $subscription->refresh();
    expect($subscription->creation_status?->value)->toBe('pending');
    expect($subscription->creation_attempts)->toBe(0);
});

it('ignores a payment without a purchase', function () {
    PaymentReference::create(['provider_resource_id' => 'tr_setup', 'status' => 'open']);
    app()->instance(MollieApiClient::class, MollieApiClient::fake([GetPaymentRequest::class => verifiedFirstCharge()]));
    app(MollieCheckoutService::class)->sync('tr_setup');
    $payment = PaymentReference::query()
        ->sole();
    expect($payment->status)->toBe('open');
    expect($payment->confirmed_at)->toBeNull();
    expect(AccessGrant::query()->count())->toBe(0);
});

it('confirms an early first payment once checkout saves the matching reference', function () {
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => verifiedFirstCharge(),
        CreateSubscriptionRequest::class => MockResponse::created([
            'resource' => 'subscription', 'id' => 'sub_original', 'status' => 'active',
        ]),
    ], true);
    app()->instance(MollieApiClient::class, $client);
    $listener = app(ReconcileMolliePayment::class)->withFakeQueueInteractions();
    $event = queuedFirstCharge();

    $listener->handle($event);
    $listener->assertReleased(15);
    expect(AccessGrant::query()->exists())->toBeFalse();

    recurringPurchaseDetails();
    $retry = new FakeJob;
    $retry->attempts = 2;
    $listener->setJob($retry);
    $listener->handle($event);

    $listener->assertNotReleased();
    expect(AccessGrant::query()->count())->toBe(1);
    expect(BillingSubscription::query()->sole()->provider_subscription_id)->toBe('sub_original');
    $client->assertSentCount(3);
});

it('leaves a paid first charge unconfirmed when the currency or customer differs', function (string $currency, string $customerId) {
    recurringPurchaseDetails();
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => verifiedFirstCharge($currency, $customerId),
    ]);
    app()->instance(MollieApiClient::class, $client);

    app(MollieCheckoutService::class)->sync('tr_setup');

    $payment = PaymentReference::query()
        ->sole();
    $purchase = Purchase::query()
        ->sole();
    expect($payment->confirmed_at)->toBeNull();
    expect($payment->status)->toBe('open');
    expect($purchase->status)->toBe('pending');
    expect(AccessGrant::query()->exists())->toBeFalse();
    expect(BillingSubscription::query()->exists())->toBeFalse();
    $client->assertSentCount(1);
})->with([
    'wrong currency' => ['USD', 'cst_test'],
    'wrong Mollie customer' => ['EUR', 'cst_other'],
]);
