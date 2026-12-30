<?php

namespace App\Enums\Billing;

enum SubscriptionCreationError: string
{
    case InvalidCreationDetails = 'invalid_creation_details';
    case LookupFailed = 'lookup_failed';
    case MultipleMatches = 'multiple_matches';
    case SubscriptionMismatch = 'subscription_mismatch';
    case NoMatchAfterReplayWindow = 'no_match_after_replay_window';
    case BillingDatePassed = 'billing_date_passed';
    case CreationRejected = 'creation_rejected';
    case CreationUncertain = 'creation_uncertain';
    case InvalidRemoteSubscription = 'invalid_remote_subscription';
}
