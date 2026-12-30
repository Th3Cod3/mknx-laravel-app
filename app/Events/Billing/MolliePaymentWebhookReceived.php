<?php

namespace App\Events\Billing;

use Illuminate\Foundation\Events\Dispatchable;

class MolliePaymentWebhookReceived
{
    use Dispatchable;

    public function __construct(public readonly string $requestId) {}
}
