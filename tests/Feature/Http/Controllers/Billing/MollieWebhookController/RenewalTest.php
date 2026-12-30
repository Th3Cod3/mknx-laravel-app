<?php

use App\Events\Billing\MolliePaymentWebhookReceived;
use App\Listeners\Billing\ReconcileMolliePayment;
use App\Models\Billing\PaymentReference;
use App\Models\Billing\WebhookRequest;
use App\Models\Members\AccessGrant;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Response;
use Illuminate\Queue\Jobs\FakeJob;
use Illuminate\Support\Facades\Queue;
use Mollie\Api\Exceptions\RequestTimeoutException;
use Mollie\Api\Exceptions\ServiceUnavailableException;
use Mollie\Api\Exceptions\TooManyRequestsException;
use Mollie\Api\Fake\MockResponse;
use Mollie\Api\Http\LinearRetryStrategy;
use Mollie\Api\Http\Requests\GetPaymentRequest;
use Mollie\Api\MollieApiClient;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

beforeEach(function (): void {
    config(['mollie.key' => 'test_1234567890']);
});

it('acknowledges the Mollie webhook without fetching the payment in the request', function () {
    Queue::fake();
    $client = MollieApiClient::fake();
    $this->app->instance(MollieApiClient::class, $client);

    $this->post(route('billing.mollie.webhook'), ['id' => 'tr_first'])
        ->assertOk()
        ->assertSeeText('OK');

    Queue::assertPushed(CallQueuedListener::class, function (CallQueuedListener $job): bool {
        expect($job->backoff)->toBe([15, 60, 300]);

        return $job->class === ReconcileMolliePayment::class
            && $job->data[0]->requestId === WebhookRequest::query()->sole()->id
            && $job->tries === 4;
    });
    $client->assertSentCount(0);
});

it('rejects non-payment IDs before creating a queued listener', function (string $id) {
    Queue::fake();

    $this->postJson(route('billing.mollie.webhook'), ['id' => $id])
        ->assertUnprocessable();

    Queue::assertNothingPushed();
})->with(['../not-a-payment', 'sub_123']);

function queuedPaymentWebhook(string $paymentId): MolliePaymentWebhookReceived
{
    Queue::fake();
    test()->post(route('billing.mollie.webhook'), ['id' => $paymentId])
        ->assertOk();

    return Queue::pushed(CallQueuedListener::class)
        ->sole()->data[0];
}

it('finishes after one payment lookup when Mollie returns 404', function () {
    $client = MollieApiClient::fake([GetPaymentRequest::class => MockResponse::notFound()]);
    app()->instance(MollieApiClient::class, $client);
    $listener = app(ReconcileMolliePayment::class)->withFakeQueueInteractions();

    $listener->handle(queuedPaymentWebhook('tr_missing'));

    $listener->assertNotReleased();
    $client->assertSentCount(1);
    expect(PaymentReference::query()->exists())->toBeFalse();
    expect(AccessGrant::query()->exists())->toBeFalse();
});

it('lets the queue retry temporary payment lookup failures', function (int $status, string $exception) {
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => MockResponse::error($status, 'Temporary failure', 'Try again later'),
    ]);
    $client->setRetryStrategy(new LinearRetryStrategy(0));
    app()->instance(MollieApiClient::class, $client);
    $listener = app(ReconcileMolliePayment::class);

    $event = queuedPaymentWebhook('tr_retry');
    expect(fn () => $listener->handle($event))->toThrow($exception);
    expect(AccessGrant::query()->exists())->toBeFalse();
})->with([
    'timeout' => [Response::HTTP_REQUEST_TIMEOUT, RequestTimeoutException::class],
    'rate limit' => [Response::HTTP_TOO_MANY_REQUESTS, TooManyRequestsException::class],
    'unavailable' => [Response::HTTP_SERVICE_UNAVAILABLE, ServiceUnavailableException::class],
]);

it('stops after one delayed check for a real payment without a checkout', function () {
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => MockResponse::ok([
            'resource' => 'payment',
            'id' => 'tr_unmatched',
            'status' => 'paid',
            'paidAt' => '2027-01-15T12:00:00Z',
            'amount' => ['currency' => 'EUR', 'value' => '20.00'],
        ]),
    ], true);
    app()->instance(MollieApiClient::class, $client);
    $listener = app(ReconcileMolliePayment::class)->withFakeQueueInteractions();
    $event = queuedPaymentWebhook('tr_unmatched');

    $listener->handle($event);
    $listener->assertReleased(15);

    $retry = new FakeJob;
    $retry->attempts = 2;
    $listener->setJob($retry);
    $listener->handle($event);

    $listener->assertNotReleased();
    $client->assertSentCount(2);
    $this->assertDatabaseHas('webhook_requests', [
        'id' => $event->requestId,
        'processing_status' => 'unmatched',
        'attempts' => 2,
    ]);
    expect(PaymentReference::query()->exists())->toBeFalse();
    expect(AccessGrant::query()->exists())->toBeFalse();
});
