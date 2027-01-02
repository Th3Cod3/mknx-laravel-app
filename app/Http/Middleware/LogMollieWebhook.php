<?php

namespace App\Http\Middleware;

use App\Models\Billing\WebhookRequest;
use App\Services\Billing\WebhookLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Track Mollie deliveries and their HTTP responses, including requests rejected before dispatch.
 *
 * @see ../../../docs/architecture/payment-workflow.md#webhook-request-tracking
 */
class LogMollieWebhook
{
    public function __construct(private readonly WebhookLog $log) {}

    /** @param Closure(Request): (Response) $next */
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(config('features.migration_mode'), Response::HTTP_FORBIDDEN);

        $start = hrtime(true);
        $delivery = new WebhookRequest;
        $delivery->provider = 'mollie';
        $route = $request->route();
        $delivery->endpoint = $route?->getName() ?? $route?->uri() ?? 'unknown';
        $delivery->method = $request->method();
        $delivery->ip_address = $request->ip();
        $delivery->received_at = now();
        $delivery->signature_status = 'not_applicable';
        $request->attributes->set(WebhookRequest::class, $delivery);

        $response = $next($request);
        $this->log->response($delivery, $response, (int) ((hrtime(true) - $start) / 1_000_000));

        return $response;
    }
}
