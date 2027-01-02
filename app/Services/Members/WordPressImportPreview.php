<?php

namespace App\Services\Members;

use App\Models\Billing\BillingCustomer;
use App\Models\Billing\BillingSubscription;
use App\Models\Billing\PaymentReference;
use App\Models\Members\Person;
use App\Models\Members\WordPressRegistration;
use App\Models\Memberships\Purchase;
use App\Models\User;
use App\Services\Memberships\BillingInterval;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

class WordPressImportPreview
{
    /**
     * @param list<array{record: ?stdClass, references: list<string>}> $registrations
     *
     * @return array{
     *     counts: array{new: int, matched: int, unchanged: int, incomplete: int, review: int, invalid: int},
     *     rows: list<array{row: int, status: string, reason: string, primary?: int, reference_conflict?: bool}>
     * }
     */
    public function compare(array $registrations): array
    {
        $valid = collect(array_column($registrations, 'record'))->filter()->reject($this->isIncomplete(...));
        $emails = $valid->map(fn (stdClass $row) => Str::lower($row->email))->unique()->values();
        $users = User::query()->whereIn(DB::raw('LOWER(email)'), $emails)->get(['id', 'email', 'person_id']);
        $usersByEmail = $users->groupBy(fn (User $user) => Str::lower($user->email));
        $provisional = Person::query()
            ->whereIn(DB::raw('LOWER(provisional_email)'), $emails)
            ->pluck('provisional_email')
            ->map(fn ($email) => Str::lower($email));
        $people = Person::query()
            ->whereIn(DB::raw('LOWER(email)'), $emails)
            ->get(['id', 'email', 'first_name', 'last_name', 'identity_review_status', 'type', 'birthdate'])
            ->groupBy(fn (Person $person) => Str::lower((string) $person->email));

        $tokens = $valid->map(fn (stdClass $row) => 'wordpress-registration-' . $row->id);
        $purchases = Purchase::query()
            ->whereIn('checkout_token', $tokens)
            ->with(['payments:id,purchase_id,provider_resource_id,status', 'subscription'])
            ->get()
            ->keyBy('checkout_token');
        $customers = BillingCustomer::query()
            ->whereIn('provider_customer_id', $valid->pluck('customer_id'))
            ->orWhereIn('payer_user_id', $users->pluck('id'))
            ->get(['id', 'payer_user_id', 'provider_customer_id', 'billing_origin']);
        $customersById = $customers->keyBy('provider_customer_id');
        $customersByPayer = $customers->keyBy('payer_user_id');
        $subscriptions = BillingSubscription::query()
            ->whereIn('provider_subscription_id', $valid->pluck('subscription.id')->filter())
            ->pluck('purchase_id', 'provider_subscription_id');
        $paymentIds = $valid->flatMap(fn (stdClass $row) => array_column($row->payments, 'id'));
        $payments = collect();
        foreach ($paymentIds->chunk(500) as $ids) {
            $references = PaymentReference::query()
                ->where('provider', 'mollie')
                ->whereIn('provider_resource_id', $ids)
                ->pluck('purchase_id', 'provider_resource_id');
            $payments = $payments->union($references);
        }

        [$duplicates, $groups, $referenceConflicts] = $this->conflicts($registrations);
        $primary = [];
        foreach ($groups as $leader => $indices) {
            foreach ($indices as $index) {
                $primary[$index] = $leader;
            }
        }
        $counts = [
            'new' => 0,
            'matched' => 0,
            'unchanged' => 0,
            'incomplete' => 0,
            'review' => 0,
            'invalid' => 0,
        ];
        $assessments = [];
        foreach ($registrations as $index => ['record' => $row]) {
            if ($row === null) {
                $status = 'invalid';
                $reason = 'Check required fields, formats and supported values.';
            } elseif (isset($duplicates[$index])) {
                $status = 'review';
                $reason = $duplicates[$index];
            } elseif ($this->isIncomplete($row)) {
                $status = 'incomplete';
                $reason = 'No subscription. All payment attempts expired, failed or were cancelled. Skip this registration.';
            } else {
                $email = Str::lower($row->email);
                $accounts = $usersByEmail->get($email, collect());
                $profiles = $people->get($email, collect());
                $purchase = $purchases->get('wordpress-registration-' . $row->id);
                $user = $accounts->first();
                $person = $profiles->first();
                $customer = $customersById->get($row->customer_id);
                $status = 'review';
                if ($row->source_conflict) {
                    $reason = 'The exporter flagged conflicting source data. Check the original WordPress registration.';
                } elseif (!in_array($row->option_id, [4, 5], true)) {
                    $reason = 'The WordPress price option does not map to an adult or child membership.';
                } elseif ($row->payments === []) {
                    $reason = 'There are no payment records for this registration.';
                } elseif (!isset($primary[$index]) && $row->subscription?->status === 'pending') {
                    $reason = 'The WordPress subscription is pending. Verify its current status with Mollie.';
                } elseif (!isset($primary[$index]) && $row->subscription && $row->subscription->status !== 'active') {
                    $reason = 'Verify this inactive WordPress subscription before linking a membership.';
                } elseif ($row->option_id === 4 && isset($row->birthdate)
                    && Carbon::parse($row->birthdate)->addYears(18)->gt($row->created_at)) {
                    $reason = 'The adult registration has a minor’s birthdate. Verify the member and guardian.';
                } elseif (!isset($primary[$index]) && !$this->hasBillingHistory($row)) {
                    $reason = 'No confirmed payment. Check the subscription and payment history with Mollie.';
                } elseif (!isset($primary[$index]) && $this->latestPaymentFailed($row) && !$this->hasPaymentIssue($row)) {
                    $reason = 'The most recent payment was unsuccessful.';
                } elseif ($row->price === '0.00') {
                    $reason = 'This registration has a zero price.';
                } elseif ($row->subscription && $row->subscription->amount !== $row->price) {
                    $reason = 'The exported subscription amount differs from the registration price.';
                } elseif (array_any($row->payments, fn ($payment) => $payment->amount !== $row->price)) {
                    $reason = 'A payment amount differs from the registration price.';
                } elseif ($provisional->contains($email) || $accounts->count() !== $profiles->count()
                    || $accounts->count() > 1
                    || ($user && (!$person || $user->person_id !== $person->id || $person->identity_review_status !== 'clear'
                        || Str::lower($person->first_name) !== Str::lower($row->first_name)
                        || Str::lower($person->last_name) !== Str::lower($row->last_name)))) {
                    $reason = 'The email and name do not identify a single verified payer profile.';
                } elseif ($person && ($person->type === 'child' || ($person->birthdate && isset($row->birthdate)
                    && $person->birthdate->toDateString() !== $row->birthdate))) {
                    $reason = 'The profile type or birthdate conflicts with the registration.';
                } elseif ($row->option_id === 5) {
                    $reason = 'Verify the child and guardian before linking access.';
                } elseif (($customer && ($customer->payer_user_id !== $user?->id
                    || (!$purchase && $customer->billing_origin !== 'wordpress')))
                    || ($user && !$customer && $customersByPayer->has($user->id))) {
                    $reason = 'The Mollie customer and payer do not match.';
                } elseif ($row->subscription && $subscriptions->has($row->subscription->id)
                    && (!$purchase || $subscriptions->get($row->subscription->id) !== $purchase->id)) {
                    $reason = 'The subscription ID is linked to a different purchase.';
                } elseif (array_any($row->payments, fn ($payment) => $payments->has($payment->id)
                    && (!$purchase || $payments->get($payment->id) !== $purchase->id))) {
                    $reason = 'A payment ID is already recorded outside this purchase.';
                } elseif ($purchase) {
                    if (!$user || $purchase->buyer_user_id !== $user->id || $purchase->person_id !== $user->person_id) {
                        $reason = 'The existing purchase has a different buyer or member.';
                    } elseif (!$customer) {
                        $reason = 'The exported Mollie customer is missing from the existing purchase records.';
                    } else {
                        $difference = $this->purchaseDifference($purchase, $row, $customer);
                        $status = $difference === null ? 'unchanged' : 'review';
                        $reason = $difference ?? 'Registration and billing references already linked.';
                    }
                } elseif ($user) {
                    $status = 'matched';
                    $reason = 'Existing payer with a matching profile.';
                } else {
                    $status = 'new';
                    $reason = 'No matching account or profile.';
                }
            }
            if ($row && in_array($status, ['new', 'matched'], true) && $this->hasPaymentIssue($row)) {
                $reason .= ' Payment issue recorded. No training access until verified.';
            }
            $assessments[] = ['row' => $index + 1, 'status' => $status, 'reason' => $reason];
        }

        $mergeable = [];
        foreach ($groups as $leader => $indices) {
            $statuses = array_unique(array_map(fn ($index) => $assessments[$index]['status'], $indices));
            $mergeable[$leader] = count($statuses) === 1 && in_array($statuses[0], ['matched', 'new'], true);
        }
        $rows = [];
        foreach ($assessments as $index => $assessment) {
            if (isset($referenceConflicts[$index])) {
                $assessment['reference_conflict'] = true;
            }
            if (isset($primary[$index]) && in_array($assessment['status'], ['new', 'matched'], true)) {
                $leader = $primary[$index];
                if ($mergeable[$leader]) {
                    $assessment['primary'] = $leader + 1;
                    $assessment['reason'] = 'Same adult, separate paid periods. Keep each subscription under one member.'
                        . ' Verify current billing with Mollie.';
                } else {
                    $assessment['status'] = 'review';
                    $assessment['reason'] = 'Check the other registrations for this payer before combining histories.';
                }
            }
            $counts[$assessment['status']]++;
            $rows[] = $assessment;
        }

        return ['counts' => $counts, 'rows' => $rows];
    }

    /** A later payment is evidence for importing history only. It never restores access for a reversed charge. */
    public function hasLaterPayment(stdClass $row): bool
    {
        if ($row->option_id !== 4 || $row->subscription?->status !== 'active') {
            return false;
        }
        $paid = null;
        $reversed = null;
        foreach ($row->payments as $payment) {
            if ($payment->status === 'charged_back') {
                $reversed = max($reversed, $payment->created_at);
            } elseif ($payment->status === 'paid') {
                $paid = max($paid, $payment->created_at);
            } else {
                return false;
            }
        }

        return $reversed !== null && $paid !== null && $paid > $reversed;
    }

    /** @param array<int, stdClass> $group */
    public function paidPeriodsOverlap(array $group): bool
    {
        $periods = [];
        $timezone = Config::string('app.gym_timezone');
        foreach ($group as $index => $row) {
            $interval = BillingInterval::parse($row->interval);
            if (!$interval) {
                return true;
            }
            foreach ($row->payments as $payment) {
                if ($payment->status === 'paid') {
                    $start = Carbon::parse($payment->created_at)->setTimezone($timezone)->startOfDay();
                    $periods[] = [$start->timestamp, $interval->endFrom($start)->timestamp, $index];
                }
            }
        }
        sort($periods);
        $lastEnd = null;
        $previous = null;
        foreach ($periods as [$start, $end, $index]) {
            if ($previous !== $index && $lastEnd !== null && $start < $lastEnd) {
                return true;
            }
            $previous = $index;
            $lastEnd = $lastEnd === null ? $end : max($lastEnd, $end);
        }

        return false;
    }

    private function hasPaymentIssue(stdClass $row): bool
    {
        return array_any($row->payments, fn ($payment) => in_array($payment->status, [
            'charged_back',
            'refunded',
            'open',
            'pending',
            'authorized',
        ], true));
    }

    private function hasBillingHistory(stdClass $row): bool
    {
        if ($this->hasPaymentIssue($row)) {
            return $row->option_id === 4 && $row->subscription?->status === 'active';
        }

        return array_any($row->payments, fn ($payment) => $payment->status === 'paid');
    }

    private function latestPaymentFailed(stdClass $row): bool
    {
        $dates = array_column($row->payments, 'created_at');
        $latest = $dates ? max($dates) : null;

        return !array_any($row->payments, fn ($payment) => $payment->created_at === $latest && $payment->status === 'paid');
    }

    private function isIncomplete(stdClass $row): bool
    {
        return !$row->source_conflict && $row->subscription === null && $row->payments !== []
            && array_all($row->payments, fn ($payment) => in_array($payment->status, [
                'expired',
                'failed',
                'cancelled',
                'canceled',
            ], true));
    }

    private function purchaseDifference(Purchase $purchase, stdClass $row, BillingCustomer $customer): ?string
    {
        $statuses = $purchase->payments->pluck('status', 'provider_resource_id');
        $subscription = $purchase->subscription;
        if (($subscription === null) !== ($row->subscription === null)) {
            return 'The subscription exists on only one side of the comparison.';
        }
        if ($subscription) {
            $differences = [
                'customer' => $subscription->billing_customer_id !== $customer->id,
                'subscription ID' => $subscription->provider_subscription_id !== $row->subscription->id,
                'status' => $subscription->status !== $row->subscription->status,
                'amount' => $subscription->provider_amount !== $row->subscription->amount,
                'currency' => $subscription->provider_currency !== $row->currency,
                'interval' => $subscription->provider_interval !== $row->interval,
            ];
            $fields = array_keys(array_filter($differences));
            if ($fields !== []) {
                return 'Stored subscription details are missing or differ: ' . implode(', ', $fields) . '.';
            }
        }

        return match (true) {
            $purchase->plan_name !== $row->plan => 'The stored plan name differs from the export.',
            $purchase->price !== $row->price => 'The stored purchase price differs from the export.',
            $purchase->currency->value !== $row->currency => 'The purchase currency differs from the export.',
            (string) $purchase->billing_interval !== $row->interval => 'The purchase billing interval differs.',
            $statuses->count() !== count($row->payments) => 'The number of recorded payments differs.',
            array_any($row->payments, fn ($payment) => $statuses->get($payment->id) !== $payment->status) => 'A payment ID or payment status differs from the export.',
            default => null,
        };
    }

    /**
     * Flag every affected row, including the first occurrence of a conflicting reference.
     *
     * @param list<array{record: ?stdClass, references: list<string>}> $registrations
     *
     * @return array{array<int, string>, array<int, list<int>>, array<int, true>}
     */
    private function conflicts(array $registrations): array
    {
        $seen = [];
        $identities = [];
        $conflicts = [];
        $referenceConflicts = [];
        $payers = [];
        $groupsByEmail = [];
        $mergeGroups = [];
        $archived = [];
        $prior = [];
        foreach (WordPressRegistration::query()->select(['registration_id', 'source_data', 'status'])->cursor() as $saved) {
            $source = $saved->source_data;
            if ($saved->status !== 'incomplete') {
                $payers[Str::lower($source->email)][$source->id] = true;
                $archived[$source->id] = true;
            }
            foreach ($source->payments as $payment) {
                $prior['payment:' . strtolower($payment->id)][] = $source->id;
            }
            if ($source->subscription) {
                $prior['subscription:' . strtolower($source->subscription->id)][] = $source->id;
            }
        }
        foreach ($registrations as $index => ['record' => $row, 'references' => $references]) {
            foreach ($references as $reference) {
                $reference = strtolower($reference);
                if ($row && array_diff($prior[$reference] ?? [], [$row->id])) {
                    $referenceConflicts[$index] = true;
                    $conflicts[$index] = 'A billing reference also appears on a different saved registration.';
                }
                if (isset($seen[$reference])) {
                    $referenceConflicts[$seen[$reference]] = $referenceConflicts[$index] = true;
                    $type = explode(':', $reference, 2)[0];
                    $conflicts[$seen[$reference]] = $conflicts[$index] = "Duplicate {$type} ID in this file.";
                }
                $seen[$reference] = $index;
            }

            if ($row === null || $this->isIncomplete($row)) {
                continue;
            }

            $email = Str::lower($row->email);
            $payers[$email][$row->id] = true;
            $groupsByEmail[$email][$index] = $row;
            $identities[$row->customer_id][$email][] = $index;
            $identities['email:' . $email][Str::lower($row->first_name . ' ' . $row->last_name)][] = $index;
        }

        foreach ($identities as $key => $groups) {
            if (count($groups) > 1) {
                $reason = match (true) {
                    str_starts_with($key, 'email:') => 'The same email is associated with different names in this file.',
                    default => 'The same Mollie customer has different emails in this file.',
                };
                foreach (array_merge(...array_values($groups)) as $index) {
                    $conflicts[$index] ??= $reason;
                }
            }
        }

        foreach ($groupsByEmail as $email => $group) {
            if (count($payers[$email]) < 2) {
                continue;
            }
            $savedCount = count(array_intersect_key($payers[$email], $archived));
            $leader = ($savedCount === 0 || $savedCount === count($group))
                && count($group) === count($payers[$email]) && !array_intersect_key($conflicts, $group)
                ? $this->primaryAdult($group) : null;
            if ($leader !== null && !$this->paidPeriodsOverlap($group)) {
                $mergeGroups[$leader] = array_keys($group);

                continue;
            }
            $differentDates = count(array_unique(array_filter(array_column($group, 'birthdate')))) > 1;
            foreach (array_keys($group) as $index) {
                $conflicts[$index] ??= match (true) {
                    $leader !== null => 'Paid periods overlap across subscriptions. Check for double billing.',
                    $differentDates => 'The same email has different birthdates in this file.',
                    default => 'Multiple registrations share this payer. Check identities and payment periods.',
                };
            }
        }

        return [$conflicts, $mergeGroups, $referenceConflicts];
    }

    /**
     * Callers check names and payer identity. Tolerate day-only differences for adults.
     *
     * @param array<int, stdClass> $group
     */
    private function primaryAdult(array $group): ?int
    {
        $month = null;
        $leader = null;
        foreach ($group as $index => $row) {
            if ($row->option_id !== 4 || $row->source_conflict || !$row->subscription
                || !array_any($row->payments, fn ($payment) => $payment->status === 'paid')) {
                return null;
            }
            if (isset($row->birthdate)) {
                $month ??= substr($row->birthdate, 0, 7);
                if (!str_starts_with($row->birthdate, $month)
                    || Carbon::parse($row->birthdate)->addYears(18)->gt($row->created_at)) {
                    return null;
                }
            }
            if ($leader === null || $row->subscription->created_at > $group[$leader]->subscription->created_at) {
                $leader = $index;
            }
        }

        return $leader;
    }
}
