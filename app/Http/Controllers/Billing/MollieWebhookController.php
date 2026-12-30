<?php

namespace App\Http\Controllers\Billing;

use App\Events\Billing\MolliePaymentWebhookReceived;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\MollieWebhookRequest;
use App\Services\Billing\WebhookLog;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

class MollieWebhookController extends Controller
{
    public function handle(MollieWebhookRequest $request, WebhookLog $log): Response
    {
        try {
            $requestId = $log->store($request, $request->validated('id'));
            MolliePaymentWebhookReceived::dispatch($requestId);
        } catch (Throwable $exception) {
            Log::error('Could not accept Mollie webhook.', ['type' => $exception::class]);

            return response('Webhook unavailable', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return response('OK');
    }
}
