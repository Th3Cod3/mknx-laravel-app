<?php

use App\Enums\Billing\WebhookStatus;
use App\Events\Billing\MolliePaymentWebhookReceived;
use App\Http\Middleware\LogMollieWebhook;
use App\Listeners\Billing\ReconcileMolliePayment;
use App\Models\Billing\PaymentReference;
use App\Models\Billing\WebhookRequest;
use App\Models\Memberships\Plan;
use App\Models\Memberships\Purchase;
use App\Models\User;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Response;
use Illuminate\Queue\Jobs\FakeJob;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Mollie\Api\Fake\MockResponse;
use Mollie\Api\Http\Requests\GetPaymentRequest;
use Mollie\Api\MollieApiClient;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    config(['mollie.key' => 'test_webhook']);
    app()->instance(MollieApiClient::class, MollieApiClient::fake());
});

it('records rejected requests without saving unvalidated input or trusting forwarded addresses', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '2001:db8::1'])
        ->withHeader('X-Forwarded-For', '192.0.2.1')
        ->postJson(route('billing.mollie.webhook'), ['id' => 'private input'])
        ->assertUnprocessable();

    $entry = WebhookRequest::query()->sole();
    expect($entry->endpoint)->toBe('billing.mollie.webhook');
    expect($entry->ip_address)->toBe('2001:db8::1');
    expect($entry->processing_status)->toBe(WebhookStatus::Invalid);
    expect($entry->http_status)->toBe(Response::HTTP_UNPROCESSABLE_ENTITY);
    expect($entry->resource_id)->toBeNull();
    expect($entry->attempts)->toBe(0);
    expect($entry->toArray())->not->toHaveKey('ip_address');
});

it('logs the matched route without storing URL parameters on rejected deliveries', function (?string $name) {
    $route = Route::post('callbacks/{account}', fn () => response()->noContent(Response::HTTP_UNPROCESSABLE_ENTITY))
        ->middleware(LogMollieWebhook::class);
    if ($name !== null) {
        $route->name($name);
    }

    $this->postJson('/callbacks/private?token=secret')->assertUnprocessable();

    expect(WebhookRequest::query()->sole()->endpoint)->toBe($name ?? 'callbacks/{account}');
})->with(['named' => 'payments.callback', 'unnamed' => [null]]);

it('samples throttled requests from one address once per minute', function () {
    Queue::fake();
    $url = route('billing.mollie.webhook');
    for ($i = 0; $i < 60; $i++) {
        $this->postJson($url, ['id' => 'tr_valid'])->assertOk();
    }

    $this->postJson($url, ['id' => 'tr_limit'])->assertTooManyRequests();
    $this->postJson($url, ['id' => 'tr_limit'])->assertTooManyRequests();

    expect(WebhookRequest::query()->where('processing_status', WebhookStatus::RateLimited)->count())->toBe(1);
    Queue::assertPushed(CallQueuedListener::class, 60);
});

it('keeps HTTP success separate from a missing provider payment', function () {
    app()->instance(MollieApiClient::class, MollieApiClient::fake([
        GetPaymentRequest::class => MockResponse::notFound(),
    ]));

    $this->post(route('billing.mollie.webhook'), ['id' => 'tr_missing'])->assertOk();

    $entry = WebhookRequest::query()->sole();
    expect($entry->processing_status)->toBe(WebhookStatus::NotFound);
    expect($entry->http_status)->toBe(Response::HTTP_OK);
    expect($entry->attempts)->toBe(1);
    expect($entry->processed_at)->not->toBeNull();
});

it('links separate deliveries to the same payment and preserves the worker outcome', function () {
    $buyer = User::factory()->create();
    $plan = Plan::create([
        'name' => 'Monthly pass',
        'kind' => 'fixed',
        'audience' => 'adult',
        'price' => '20.00',
        'currency' => 'EUR',
        'duration_days' => 30,
    ]);
    $purchase = Purchase::create([
        'buyer_user_id' => $buyer->id,
        'person_id' => $buyer->person_id,
        'plan_id' => $plan->id,
        'checkout_token' => (string) Str::uuid(),
        'plan_name' => $plan->name,
        'kind' => $plan->kind,
        'price' => $plan->price,
        'currency' => 'EUR',
        'duration_days' => 30,
    ]);
    $payment = PaymentReference::create(['purchase_id' => $purchase->id, 'provider_resource_id' => 'tr_paid']);
    app()->instance(MollieApiClient::class, MollieApiClient::fake([
        GetPaymentRequest::class => MockResponse::ok([
            'resource' => 'payment',
            'id' => 'tr_paid',
            'status' => 'paid',
            'paidAt' => now()->toIso8601String(),
            'amount' => ['currency' => 'EUR', 'value' => '20.00'],
        ]),
    ], true));

    $this->post(route('billing.mollie.webhook'), ['id' => 'tr_paid'])->assertOk();
    $this->post(route('billing.mollie.webhook'), ['id' => 'tr_paid'])->assertOk();

    $statuses = WebhookRequest::query()
        ->where('payment_reference_id', $payment->id)
        ->pluck('processing_status');
    expect($statuses->all())->toEqualCanonicalizing([WebhookStatus::Verified, WebhookStatus::Duplicate]);
    $this->assertDatabaseCount('access_grants', 1);
});

it('records retries and final failure on the queued delivery without storing exception text', function () {
    Queue::fake();
    $this->post(route('billing.mollie.webhook'), ['id' => 'tr_retry'])->assertOk();
    $entry = WebhookRequest::query()->sole();
    expect($entry->processing_status)->toBe(WebhookStatus::Queued);
    $event = Queue::pushed(CallQueuedListener::class)->sole()->data[0];
    expect($event->requestId)->toBe($entry->id);
    expect(get_object_vars($event))->toBe(['requestId' => $entry->id]);

    app()->instance(MollieApiClient::class, MollieApiClient::fake([
        GetPaymentRequest::class => static function (): never {
            throw new RuntimeException('private exception');
        },
    ], true));
    $listener = app(ReconcileMolliePayment::class);
    foreach ([1, 2] as $attempt) {
        $job = new FakeJob;
        $job->attempts = $attempt;
        $listener->setJob($job);
        expect(fn () => $listener->handle($event))->toThrow(RuntimeException::class, 'private exception');
        expect($entry->refresh()->processing_status)->toBe(WebhookStatus::Retrying);
    }
    $listener->failed($event, new RuntimeException('private exception'));

    expect($entry->refresh()->processing_status)->toBe(WebhookStatus::Failed);
    expect($entry->attempts)->toBe(2);
    expect($entry->failure_reason)->toBe('worker_failed');
    expect($entry->processed_at)->not->toBeNull();
    $this->assertDatabaseCount('webhook_requests', 1);
});

it('returns 500 without dispatching if the delivery cannot be stored', function (bool $throws) {
    Queue::fake();
    WebhookRequest::creating(static function () use ($throws): bool {
        if ($throws) {
            throw new RuntimeException('Private storage failure');
        }

        return false;
    });

    $this->post(route('billing.mollie.webhook'), ['id' => 'tr_valid'])
        ->assertInternalServerError()
        ->assertDontSee('Private storage failure');

    Queue::assertNothingPushed();
    $this->assertDatabaseCount('webhook_requests', 0);
})->with(['exception' => true, 'cancelled save' => false]);

it('returns 500 and marks the saved delivery failed when dispatch fails', function () {
    config(['queue.default' => 'unavailable_queue']);

    $this->post(route('billing.mollie.webhook'), ['id' => 'tr_valid'])
        ->assertInternalServerError()
        ->assertDontSee('unavailable_queue');

    $this->assertDatabaseHas('webhook_requests', [
        'resource_id' => 'tr_valid',
        'http_status' => Response::HTTP_INTERNAL_SERVER_ERROR,
        'processing_status' => WebhookStatus::Failed->value,
        'failure_reason' => 'dispatch_failed',
    ]);
});

it('fails the worker attempt before contacting Mollie if the delivery is missing', function () {
    $event = new MolliePaymentWebhookReceived((string) Str::uuid());
    $listener = app(ReconcileMolliePayment::class);

    expect(fn () => $listener->handle($event))->toThrow(RuntimeException::class, 'Mollie webhook payment ID unavailable.');
    app(MollieApiClient::class)->assertSentCount(0);
});

it('can verify a queued delivery after thirty days', function () {
    Queue::fake();
    app()->instance(MollieApiClient::class, MollieApiClient::fake([
        GetPaymentRequest::class => MockResponse::notFound(),
    ]));
    $this->post(route('billing.mollie.webhook'), ['id' => 'tr_old'])->assertOk();
    $entry = WebhookRequest::query()->sole();
    $this->travel(31)->days();

    app(ReconcileMolliePayment::class)->handle(new MolliePaymentWebhookReceived($entry->id));

    expect($entry->refresh()->processing_status)->toBe(WebhookStatus::NotFound);
});
