<?php

namespace App\Services\Billing;

use App\Enums\Memberships\PlanKind;
use App\Models\Billing\BillingCustomer;
use App\Models\Billing\PaymentReference;
use App\Models\Members\Person;
use App\Models\Memberships\Plan;
use App\Models\Memberships\Purchase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Mollie\Api\Exceptions\MollieException;
use Mollie\Api\Http\Requests\CancelPaymentRequest;
use Mollie\Api\Http\Requests\GetPaymentRequest;
use Mollie\Api\MollieApiClient;
use Mollie\Api\Resources\Payment;

class CheckoutLifecycle
{
    public const array TERMINAL_FAILURES = ['failed', 'expired', 'canceled'];

    public function __construct(private readonly MollieApiClient $mollie) {}

    /** Lock recipients before the first snapshot read, including when no purchase exists yet. */
    public function lockMember(string $personId): Person
    {
        return Person::query()
            ->lockForUpdate()
            ->findOrFail($personId);
    }

    /**
     * Return the reason a membership is blocked, or null if these access rules allow it.
     * Stamp cards are independent. An active or pending subscription blocks both membership
     * types, and access left after cancellation can still prevent a switch to a fixed term.
     */
    public function membershipConflict(Person $person, PlanKind $kind): ?string
    {
        if ($kind === PlanKind::StampCard) {
            return null;
        }

        $hasSubscription = $person->billingSubscriptions()
            ->whereIn('billing_subscriptions.status', ['active', 'pending'])
            ->exists();
        if ($hasSubscription) {
            return $kind === PlanKind::Fixed
                ? 'This member already has an active or pending subscription. You can buy a fixed-duration membership once the subscription ends.'
                : 'This member already has an active or pending subscription. Contact staff before starting another.';
        }

        $otherKind = $kind === PlanKind::Recurring ? PlanKind::Fixed : PlanKind::Recurring;
        $hasOtherMembership = $person->accessGrants()
            ->active()
            ->where('kind', $otherKind)
            ->exists();
        if (!$hasOtherMembership) {
            return null;
        }

        return $kind === PlanKind::Recurring
            ? 'This member has an active fixed-duration membership. You can extend it now or wait until it expires to buy a recurring subscription.'
            : 'This member still has access from a subscription. You can buy a fixed-duration membership once that access expires.';
    }

    /**
     * With the member locked, close expired or failed checkouts before looking for a match.
     * Only the same buyer can resume a single pending checkout with unchanged plan terms.
     *
     * @throws ValidationException if an existing checkout blocks a new purchase and cannot be resumed
     *
     * @return Purchase|null the matching purchase, or null when no checkout remains reserved
     */
    public function resumeRecurring(Person $person, string $buyerId, Plan $plan): ?Purchase
    {
        $pending = Purchase::query()
            ->where('person_id', $person->id)
            ->where('kind', PlanKind::Recurring)
            ->whereIn('status', ['pending', 'requires_review'])
            ->orderBy('id')
            ->get();
        $resume = null;
        foreach ($pending as $purchase) {
            if (!$purchase->isLaravelCheckout() || $purchase->status === 'requires_review') {
                throw ValidationException::withMessages(['plan_id' => 'Please contact staff about this member’s existing checkout.']);
            }

            if ($this->closeUnpaid($purchase, false)) {
                continue;
            }

            if ($purchase->buyer_user_id !== $buyerId) {
                throw ValidationException::withMessages(['plan_id' => 'This member already has a pending checkout.']);
            }

            if ($resume || $purchase->plan_id !== $plan->id || $purchase->price !== $plan->price
                || $purchase->billing_interval !== $plan->billing_interval
                || $purchase->terms !== $plan->terms || $purchase->weekly_limit !== $plan->weekly_limit) {
                throw ValidationException::withMessages(['plan_id' => 'Cancel the previous checkout before changing plans.']);
            }

            $resume = $purchase;
        }

        return $resume;
    }

    /**
     * Recheck the purchase under the member lock in case payment completed after the buyer opened the page.
     * Leave the checkout reserved if any attempt could still collect payment.
     *
     * @see ../../../docs/architecture/payment-examples.md#cancel-an-open-recurring-checkout
     */
    public function cancel(Purchase $purchase): void
    {
        DB::transaction(function () use ($purchase): void {
            $this->lockMember($purchase->person_id);
            $purchase->refresh();
            if (!$purchase->isLaravelCheckout() || $purchase->kind !== PlanKind::Recurring
                || $purchase->status !== 'pending' || $purchase->subscription()->exists()
                || !$this->closeUnpaid($purchase, true)) {
                throw ValidationException::withMessages(['payment' => 'This checkout cannot be canceled. Check the payment status or contact staff.']);
            }
        });
    }

    /**
     * Close a recurring checkout only when no attempt can still collect payment.
     *
     * The caller must hold the member lock. Check every local reference before contacting
     * Mollie so an open link cannot hide another reference that requires staff review.
     *
     * @param bool $cancel Request cancellation of open, cancelable payments. Otherwise only check their status.
     *
     * @throws ValidationException if a reference is ineligible, verification fails or a payment is still processing on resume
     *
     * @return bool True if the purchase was closed. False keeps it reserved, including when
     *              a buyer starts checkout for the first time and no payment exists yet.
     *
     * @see ../../../docs/architecture/payment-examples.md#ineligible-payment-reference
     */
    public function closeUnpaid(Purchase $purchase, bool $cancel): bool
    {
        $attempts = $purchase->payments()->orderBy('id')->get();
        $last = $attempts->last();
        if (!$last && !$cancel) {
            return false;
        }

        foreach ($attempts as $attempt) {
            if ($attempt->confirmed_at || $attempt->billing_subscription_id || $attempt->provider !== 'mollie'
                || $attempt->resource_type !== 'payment' || $attempt->status === 'requires_review') {
                throw ValidationException::withMessages(['payment' => 'This payment requires staff review.']);
            }
        }

        $hasOpenPayment = false;
        foreach ($attempts as $attempt) {
            if (in_array($attempt->status, self::TERMINAL_FAILURES, true)) {
                continue;
            }

            try {
                $remote = $this->mollie->send(new GetPaymentRequest($attempt->provider_resource_id));
                $this->verifyAttempt($purchase, $attempt, $remote);
                if ($cancel && $remote->isOpen() && $remote->isCancelable === true) {
                    $remote = $this->mollie->send(new CancelPaymentRequest($attempt->provider_resource_id));
                    $this->verifyAttempt($purchase, $attempt, $remote);
                }
            } catch (MollieException) {
                throw ValidationException::withMessages(['payment' => 'Could not verify the previous payment with Mollie. Try again later.']);
            }

            if (!in_array($remote->status, self::TERMINAL_FAILURES, true)) {
                if ($cancel) {
                    return false;
                }
                if (!$remote->isOpen()) {
                    throw ValidationException::withMessages(['payment' => 'A payment is being processed. Wait for confirmation before trying again.']);
                }

                $hasOpenPayment = true;

                continue;
            }
            $attempt->update(['status' => $remote->status]);
        }

        if ($hasOpenPayment) {
            return false;
        }

        $purchase->update(['status' => $cancel ? 'canceled' : $last->status]);

        return true;
    }

    /**
     * Check the same unpaid first charge before and after a cancellation request.
     * A matching ID alone cannot establish that the amount, currency and payer match the purchase.
     */
    private function verifyAttempt(Purchase $purchase, PaymentReference $attempt, Payment $remote): void
    {
        if ($remote->id !== $attempt->provider_resource_id || $remote->subscriptionId || $remote->isPaid()
            || ($remote->amount->value ?? null) !== $purchase->price || ($remote->amount->currency ?? null) !== $purchase->currency->value
            || !$remote->customerId || !BillingCustomer::query()
                ->where('billing_origin', 'laravel')
                ->where('payer_user_id', $purchase->buyer_user_id)
                ->where('provider_customer_id', $remote->customerId)
                ->exists()) {
            throw ValidationException::withMessages(['payment' => 'The previous payment could not be released. Contact staff for help.']);
        }
    }
}
