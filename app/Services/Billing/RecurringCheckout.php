<?php

namespace App\Services\Billing;

use App\Models\Members\Person;

class RecurringCheckout
{
    public const array TERMINAL_FAILURES = ['failed', 'expired', 'canceled'];

    /** Lock recipients before the first snapshot read, including when no purchase exists yet. */
    public function lockMember(string $personId): Person
    {
        return Person::query()
            ->lockForUpdate()
            ->findOrFail($personId);
    }

    public function hasSubscription(Person $person): bool
    {
        return $person->billingSubscriptions()
            ->whereIn('billing_subscriptions.status', ['active', 'pending'])
            ->exists();
    }
}
