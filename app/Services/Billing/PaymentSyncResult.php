<?php

namespace App\Services\Billing;

use App\Enums\Billing\WebhookStatus;

final readonly class PaymentSyncResult
{
    public function __construct(
        public WebhookStatus $status,
        public ?string $paymentReferenceId = null,
        public ?string $reason = null,
        public ?string $subscriptionId = null,
    ) {}
}
