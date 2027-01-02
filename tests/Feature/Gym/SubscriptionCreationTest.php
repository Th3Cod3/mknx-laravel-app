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
function recurringPurchaseDetails(string $interval = '1 month'): array
{
    $user = User::factory()
        ->create();
    $plan = Plan::create([
        'name' => 'Monthly',
        'kind' => 'recurring',
        'audience' => 'adult',
        'price' => '20.00',
        'currency' => 'EUR',
        'billing_interval' => $interval,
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
        'billing_interval' => $interval,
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

it('uses the purchased interval for access and the first scheduled Mollie charge', function (string $interval, string $wire, string $date) {
    $remote = recurringPurchaseDetails($interval);
    $this->travelTo(Carbon::parse('2027-01-31 12:00:00 UTC'));
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => verifiedFirstCharge(),
        CreateSubscriptionRequest::class => static function (PendingRequest $request) use ($remote, $wire, $date): MockResponse {
            $payload = json_decode((string) $request->createPsrRequest()->getBody(), true, flags: JSON_THROW_ON_ERROR);
            expect($payload['interval'])->toBe($wire)
                ->and($payload['startDate'])->toBe($date);

            return MockResponse::created([...$remote, 'interval' => $wire, 'startDate' => $date]);
        },
    ], true);
    app()->instance(MollieApiClient::class, $client);

    expect(app(MollieCheckoutService::class)->sync('tr_setup')->status)->toBe(WebhookStatus::Verified);
    $client->assertSentCount(2);
    expect(AccessGrant::query()->sole()->ends_at?->setTimezone('Europe/Amsterdam')->toDateTimeString())
        ->toBe($date . ' 00:00:00');
})->with([
    ['1 day', '1 day', '2027-02-01'],
    ['2 weeks', '2 weeks', '2027-02-14'],
    ['1 month', '1 month', '2027-02-28'],
    ['3 months', '3 months', '2027-04-30'],
    ['1 year', '12 months', '2028-01-31'],
]);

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

it('reconciles the first grant with the confirmed schedule only within the first billing cycle', function (
    string $interval,
    string $nextDate,
    string $status,
    string $expiry,
) {
    $this->travelTo(Carbon::parse($interval === '1 day' ? '2027-03-27 12:00:00 UTC' : '2027-03-21 12:00:00 UTC'));
    $remote = recurringPurchaseDetails($interval);
    $remote['interval'] = $interval;
    $remote['startDate'] = '2027-03-28';
    $remote['nextPaymentDate'] = $nextDate;
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => verifiedFirstCharge(),
        CreateSubscriptionRequest::class => MockResponse::created($remote),
    ], true);
    app()->instance(MollieApiClient::class, $client);

    app(MollieCheckoutService::class)->sync('tr_setup');

    $subscription = BillingSubscription::query()->sole();
    expect($subscription->creation_status?->value)->toBe($status);
    expect($subscription->provider_subscription_id)->toBe('sub_original');
    expect($subscription->provider_next_payment_date?->toDateString())->toBe($status === 'completed' ? $nextDate : null);
    expect(AccessGrant::query()->sole()->ends_at?->toDateTimeString())->toBe($expiry);
    $client->assertSentCount(2);
})->with([
    'matching daily schedule' => ['1 day', '2027-03-28', 'completed', '2027-03-27 23:00:00'],
    'three days across daylight saving' => ['1 week', '2027-03-31', 'completed', '2027-03-30 22:00:00'],
    'four days late' => ['1 week', '2027-04-01', 'requires_review', '2027-03-27 23:00:00'],
    'next daily cycle' => ['1 day', '2027-03-29', 'requires_review', '2027-03-27 23:00:00'],
    'invalid date' => ['1 day', '2027-03-32', 'requires_review', '2027-03-27 23:00:00'],
    'early charge' => ['1 week', '2027-03-27', 'requires_review', '2027-03-27 23:00:00'],
]);

it('flags a conflicting start date even when Mollie omits the next payment date', function () {
    $remote = recurringPurchaseDetails();
    $remote['startDate'] = '2027-02-16';
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => verifiedFirstCharge(),
        CreateSubscriptionRequest::class => MockResponse::created($remote),
    ], true);
    app()->instance(MollieApiClient::class, $client);

    app(MollieCheckoutService::class)->sync('tr_setup');

    $subscription = BillingSubscription::query()->sole();
    expect($subscription->creation_status?->value)->toBe('requires_review');
    expect($subscription->errors[0]['reason'])->toBe('subscription_mismatch');
    expect($subscription->provider_subscription_id)->toBe('sub_original');
    expect($subscription->next_retry_at)->toBeNull();
    expect(AccessGrant::query()->sole()->ends_at?->toDateTimeString())->toBe('2027-02-14 23:00:00');
    $client->assertSentCount(2);
});

it('preserves a staff adjustment when Mollie confirms a later first charge', function () {
    $remote = recurringPurchaseDetails();
    $remote['nextPaymentDate'] = '2027-02-16';
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => verifiedFirstCharge(),
        CreateSubscriptionRequest::class => static function () use ($remote): MockResponse {
            AccessGrant::query()->sole()->update(['ends_at' => '2027-02-20 23:00:00']);

            return MockResponse::created($remote);
        },
    ], true);
    app()->instance(MollieApiClient::class, $client);

    app(MollieCheckoutService::class)->sync('tr_setup');

    $subscription = BillingSubscription::query()->sole();
    expect($subscription->creation_status?->value)->toBe('requires_review');
    expect($subscription->errors[0]['reason'])->toBe('subscription_mismatch');
    expect(AccessGrant::query()->sole()->ends_at?->toDateTimeString())->toBe('2027-02-20 23:00:00');
    $client->assertSentCount(2);
});

it('recovers a remote success after a failed local write outside the idempotency window', function () {
    $remote = recurringPurchaseDetails();
    $remote['nextPaymentDate'] = '2027-02-16';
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
    expect(AccessGrant::query()->sole()->ends_at?->toDateTimeString())->toBe('2027-02-14 23:00:00');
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
    expect($linked->provider_next_payment_date?->toDateString())->toBe('2027-02-16');
    expect(AccessGrant::query()->sole()->ends_at?->toDateTimeString())->toBe('2027-02-15 23:00:00');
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

it('never creates a new schedule for imported or externally managed subscriptions', function (string $origin, string $owner) {
    $remote = recurringPurchaseDetails();
    $subscription = BillingSubscription::create([
        'purchase_id' => $remote['metadata']['purchase_id'],
        'billing_customer_id' => BillingCustomer::query()->sole()->id,
        'billing_origin' => $origin,
        'billing_owner' => $owner,
        'creation_status' => 'pending',
    ]);
    app()->instance(MollieApiClient::class, MollieApiClient::fake([]));
    app(MollieSubscriptionService::class)->ensureCreated($subscription->id, null);
    $subscription->refresh();
    expect($subscription->creation_status?->value)->toBe('pending');
    expect($subscription->creation_attempts)->toBe(0);
})->with([
    'before transfer' => ['wordpress', 'wordpress'],
    'after transfer' => ['wordpress', 'laravel'],
    'externally managed' => ['laravel', 'wordpress'],
]);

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
