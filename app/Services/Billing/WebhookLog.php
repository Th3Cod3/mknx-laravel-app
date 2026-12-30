<?php

namespace App\Services\Billing;

use App\Enums\Billing\WebhookStatus;
use App\Models\Billing\WebhookRequest;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class WebhookLog
{
    /**
     * Save the delivery as queued before dispatching the verification event.
     *
     * @param string $paymentId the Mollie payment ID (`tr_…`), validated for format only
     *
     * @return string UUIDv7 of the saved webhook delivery
     */
    public function store(Request $request, string $paymentId): string
    {
        $delivery = $request->attributes->get(WebhookRequest::class);
        if (!$delivery instanceof WebhookRequest) {
            throw new RuntimeException('Missing webhook request context.');
        }

        $delivery->resource_id = $paymentId;
        $delivery->processing_status = WebhookStatus::Queued;
        if (!$delivery->save()) {
            throw new RuntimeException('Webhook request was not saved.');
        }

        return $delivery->id;
    }

    /**
     * Record the HTTP status and duration of a Mollie webhook request.
     *
     * - Preserve the worker's result if verification finishes before the HTTP response is logged.
     * - Mark a 5xx response as `dispatch_failed` only while the delivery is still queued.
     * - Record validation failures and other rejected requests even if they never reached the queue.
     * - Sample at most one 429 response per IP address every 60 seconds.
     * - Skip a second insert if saving the validated payment ID failed.
     *
     * @param int $duration elapsed HTTP request time in milliseconds
     *
     * @see ../../../docs/architecture/payment-workflow.md#webhook-request-tracking
     */
    public function response(WebhookRequest $delivery, Response $response, int $duration): void
    {
        $this->record(function () use ($delivery, $response, $duration): void {
            $status = $response->getStatusCode();
            $delivery->http_status = $status;
            $delivery->duration_ms = max(0, $duration);

            if (!$delivery->exists) {
                if ($delivery->resource_id !== null) {
                    return;
                }

                if ($status === Response::HTTP_TOO_MANY_REQUESTS) {
                    if (!Cache::add('mollie:throttled:' . $delivery->ip_address, true, 60)) {
                        return;
                    }

                    $delivery->processing_status = WebhookStatus::RateLimited;
                } elseif (($response->exception ?? null) instanceof ValidationException || $status === Response::HTTP_UNPROCESSABLE_ENTITY) {
                    $delivery->processing_status = WebhookStatus::Invalid;
                    $delivery->failure_reason = 'invalid_payment_id';
                } elseif ($response->isSuccessful()) {
                    return;
                } else {
                    $delivery->processing_status = WebhookStatus::Failed;
                    $delivery->failure_reason = 'request_failed';
                }

                $delivery->processed_at = now();
            }

            // Only write dirty HTTP fields: a fast worker may already have finished.
            $delivery->save();
            if ($response->isServerError()) {
                WebhookRequest::query()
                    ->where('id', $delivery->id)
                    ->where('processing_status', WebhookStatus::Queued)
                    ->update([
                        'processing_status' => WebhookStatus::Failed,
                        'failure_reason' => 'dispatch_failed',
                        'processed_at' => now(),
                    ]);
            }
        });
    }

    /**
     * Count a new worker attempt and clear any previous failure reason.
     *
     * @param string $id webhook delivery UUIDv7, shared across worker attempts
     *
     * @return string the Mollie payment ID (`tr_…`) to verify
     */
    public function beginProcessing(string $id): string
    {
        $delivery = WebhookRequest::query()
            ->useWritePdo()
            ->where('id', $id)
            ->where('provider', 'mollie')
            ->first();

        $paymentId = $delivery?->resource_id;
        if (!$delivery || !$paymentId) {
            throw new RuntimeException('Mollie webhook payment ID unavailable.');
        }

        $delivery->increment('attempts', 1, [
            'processing_status' => WebhookStatus::Processing,
            'processed_at' => null,
            'failure_reason' => null,
        ]);

        return $paymentId;
    }

    /**
     * Record the worker result and leave the delivery open if a retry is pending.
     *
     * @param string $id webhook delivery UUIDv7
     * @param string|null $reason short reason code, never raw exception text
     * @param string|null $paymentReferenceId UUIDv7 of the matching local payment reference
     */
    public function outcome(string $id, WebhookStatus $status, ?string $reason = null, ?string $paymentReferenceId = null): void
    {
        $this->record(function () use ($id, $status, $reason, $paymentReferenceId): void {
            $changes = [
                'processing_status' => $status,
                'failure_reason' => $reason,
                'processed_at' => $status === WebhookStatus::Retrying ? null : now(),
            ];
            if ($paymentReferenceId !== null) {
                $changes['payment_reference_id'] = $paymentReferenceId;
            }

            WebhookRequest::query()
                ->where('id', $id)
                ->update($changes);
        });
    }

    /** Log write failures without interrupting the HTTP response or masking a worker exception. */
    private function record(Closure $write): void
    {
        try {
            $write();
        } catch (Throwable $exception) {
            Log::warning('Webhook log unavailable.', ['type' => $exception::class]);
        }
    }
}
