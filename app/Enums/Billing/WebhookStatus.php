<?php

namespace App\Enums\Billing;

enum WebhookStatus: string
{
    case Queued = 'queued';
    case Invalid = 'invalid';
    case RateLimited = 'rate_limited';
    case Processing = 'processing';
    case Verified = 'verified';
    case NotFound = 'not_found';
    case Unmatched = 'unmatched';
    case Duplicate = 'duplicate';
    case Retrying = 'retrying';
    case Failed = 'failed';
    case RequiresReview = 'requires_review';
    case Ignored = 'ignored';
}
