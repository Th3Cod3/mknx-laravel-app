<?php

namespace App\Enums\Billing;

enum SubscriptionCreationStatus: string
{
    case Pending = 'pending';
    case Creating = 'creating';
    case Reconciling = 'reconciling';
    case Completed = 'completed';
    case Failed = 'failed';
    case RequiresReview = 'requires_review';
}
