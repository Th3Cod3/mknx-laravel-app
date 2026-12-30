<?php

namespace App\Listeners\Billing;

use App\Enums\Billing\WebhookStatus;
use App\Events\Billing\MolliePaymentWebhookReceived;
use App\Services\Billing\MollieCheckoutService;
use App\Services\Billing\WebhookLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Verify a Mollie payment and record each queue attempt against the same webhook delivery UUID.
 *
 * A webhook can arrive before checkout saves the payment reference. If the first attempt
 * finds the payment at Mollie but no local match, release the job once after 15 seconds.
 * Verification errors and unfinished subscription setup follow the queue backoff schedule.
 *
 * @see ../../../docs/architecture/payment-workflow.md#who-retries-what
 */
class ReconcileMolliePayment implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 4;

    public int $timeout = 75;

    /** @var list<int> */
    public array $backoff = [15, 60, 300];

    public function __construct(
        private readonly MollieCheckoutService $mollie,
        private readonly WebhookLog $log,
    ) {}

    public function handle(MolliePaymentWebhookReceived $event): void
    {
        $id = $event->requestId;

        try {
            $paymentId = $this->log->beginProcessing($id);
            $result = $this->mollie->sync($paymentId);
        } catch (Throwable $exception) {
            $this->log->outcome($id, WebhookStatus::Retrying, 'verification_error');

            throw $exception;
        }

        if ($result->status === WebhookStatus::Retrying) {
            $this->log->outcome($id, $result->status, $result->reason, $result->paymentReferenceId);

            throw new RuntimeException('Mollie subscription setup is still pending.');
        }

        if ($result->reason === 'checkout_missing') {
            if ($this->attempts() === 1) {
                $this->log->outcome($id, WebhookStatus::Retrying, $result->reason);
                $this->release($this->backoff[0]);

                return;
            }

            Log::warning('Mollie payment has no matching checkout.', ['mollie_payment_id' => $paymentId]);
        }

        $this->log->outcome($id, $result->status, $result->reason, $result->paymentReferenceId);
    }

    public function failed(MolliePaymentWebhookReceived $event, Throwable $exception): void
    {
        $this->log->outcome($event->requestId, WebhookStatus::Failed, 'worker_failed');
    }
}
