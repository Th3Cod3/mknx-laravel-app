<?php

namespace App\Services\Billing;

use App\Enums\Billing\SubscriptionCreationStatus;
use App\Enums\Billing\WebhookStatus;
use App\Enums\Memberships\PlanKind;
use App\Models\Billing\BillingCustomer;
use App\Models\Billing\BillingSubscription;
use App\Models\Billing\PaymentReference;
use App\Models\Memberships\Purchase;
use App\Services\Members\MemberAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Mollie\Api\Exceptions\NotFoundException;
use Mollie\Api\Http\Requests\GetPaymentRequest;
use Mollie\Api\MollieApiClient;
use Mollie\Api\Resources\Payment;

class MollieCheckoutService
{
    public function __construct(
        private readonly MollieApiClient $mollie,
        private readonly MemberAccessService $access,
        private readonly RecurringCheckout $recurring,
        private readonly MollieSubscriptionService $subscriptions,
    ) {}

    /**
     * Verify a Mollie payment and grant training access once for each eligible paid charge.
     *
     * Fetch the current payment from Mollie by ID (tr_…). Ignore subscription renewals.
     * For one-time purchases and first subscription payments:
     *
     * - Match the payment ID to the local reference and check the purchase amount and currency.
     * - Lock the member and verify the recipient for fixed and recurring memberships.
     * - Verify the payer's Mollie customer ID for a first subscription payment.
     * - Record unpaid statuses without granting access. Flag conflicting paid memberships for review.
     *
     * Confirm the payment, mark the purchase as paid and grant access in one transaction:
     *
     * - Fixed duration: start now or extend from the member's latest fixed-term expiry.
     * - Stamp card: grant the purchased visits for the card's validity period.
     * - Recurring: grant the first billing period and save a pending subscription.
     *
     * Create the Mollie subscription after commit so a setup failure preserves paid access.
     * A repeat confirmation can resume setup without granting the same period twice.
     *
     * @return PaymentSyncResult A verified payment can still be unpaid. Check confirmed_at for access grants.
     *
     * @see ../../../docs/architecture/payment-workflow.md#payment-verification-call-stack
     */
    public function sync(string $paymentId): PaymentSyncResult
    {
        $this->assertConfigured();

        try {
            $remote = $this->mollie->send(new GetPaymentRequest($paymentId));
        } catch (NotFoundException) {
            return new PaymentSyncResult(WebhookStatus::NotFound, reason: 'payment_not_found');
        }

        if ($remote->id !== $paymentId) {
            return new PaymentSyncResult(WebhookStatus::Unmatched, reason: 'payment_id_mismatch');
        }

        if ($remote->subscriptionId) {
            return new PaymentSyncResult(WebhookStatus::Ignored, reason: 'renewal');
        }

        $checkout = Purchase::query()
            ->whereHas('payments', function (Builder $query) use ($paymentId): void {
                $query->where('provider', 'mollie')
                    ->where('resource_type', 'payment')
                    ->where('provider_resource_id', $paymentId);
            })
            ->first(['kind', 'person_id']);
        if (!$checkout) {
            return new PaymentSyncResult(WebhookStatus::Unmatched, reason: 'checkout_missing');
        }

        $recipient = $checkout->kind === PlanKind::StampCard ? null : $checkout->person_id;
        $result = DB::transaction(function () use ($paymentId, $remote, $recipient): PaymentSyncResult {
            $person = $recipient ? $this->recurring->lockMember($recipient) : null;
            $payment = PaymentReference::query()
                ->where('provider', 'mollie')
                ->where('resource_type', 'payment')
                ->where('provider_resource_id', $paymentId)
                ->lockForUpdate()
                ->first();

            if (!$payment || $payment->provider_resource_id !== $paymentId) {
                return new PaymentSyncResult(WebhookStatus::Unmatched, reason: 'reference_mismatch');
            }

            if ($payment->status === 'requires_review') {
                return new PaymentSyncResult(WebhookStatus::RequiresReview, $payment->id);
            }

            $purchase = $payment->purchase;
            if (!$purchase || !$this->matchesPurchase($remote, $purchase)) {
                return new PaymentSyncResult(WebhookStatus::Unmatched, $payment->id, 'purchase_mismatch');
            }

            if ($purchase->kind !== PlanKind::StampCard && (!$person || $person->id !== $purchase->person_id)) {
                return new PaymentSyncResult(WebhookStatus::Unmatched, $payment->id, 'recipient_mismatch');
            }

            $paid = $remote->status === 'paid' && $remote->isPaid();
            if ($purchase->kind === PlanKind::Recurring) {
                $customer = BillingCustomer::query()
                    ->firstWhere('payer_user_id', $purchase->buyer_user_id);
                if (!$customer || $remote->customerId !== $customer->provider_customer_id) {
                    return new PaymentSyncResult(WebhookStatus::Unmatched, $payment->id, 'customer_mismatch');
                }
            }

            if ($payment->confirmed_at || $payment->billing_subscription_id !== null) {
                $subscriptionId = $paid && $payment->confirmed_at && $purchase->kind === PlanKind::Recurring
                    ? $payment->billing_subscription_id
                    : null;

                return new PaymentSyncResult(WebhookStatus::Duplicate, $payment->id, subscriptionId: $subscriptionId);
            }

            if ($purchase->kind === PlanKind::Recurring) {
                if ($paid && ($purchase->status !== 'pending' || $this->recurring->hasSubscription($person))) {
                    $payment->update(['status' => 'requires_review']);
                    if ($purchase->status !== 'paid') {
                        $purchase->update(['status' => 'requires_review']);
                    }
                    Log::warning('Duplicate first subscription payment requires manual review.', [
                        'purchase_id' => $purchase->id, 'mollie_payment_id' => $paymentId,
                    ]);

                    return new PaymentSyncResult(WebhookStatus::RequiresReview, $payment->id, 'membership_conflict');
                }

                if (in_array($payment->status, RecurringCheckout::TERMINAL_FAILURES, true)) {
                    return new PaymentSyncResult(WebhookStatus::Ignored, $payment->id, 'closed_attempt');
                }
            }

            $payment->update(['status' => $remote->status]);
            if (!$paid) {
                if (
                    $purchase->kind === PlanKind::Recurring
                    && $purchase->status === 'pending'
                    && in_array($remote->status, RecurringCheckout::TERMINAL_FAILURES, true)
                    && !$purchase->payments()
                        ->whereNotIn('status', RecurringCheckout::TERMINAL_FAILURES)
                        ->exists()
                ) {
                    $purchase->update(['status' => $remote->status]);
                }

                return new PaymentSyncResult(WebhookStatus::Verified, $payment->id);
            }

            $starts = $this->access->periodStart($purchase);
            $ends = $this->access->periodEnd($starts, $purchase);
            if ($purchase->kind === PlanKind::Recurring) {
                $subscription = BillingSubscription::create([
                    'purchase_id' => $purchase->id,
                    'billing_customer_id' => $customer->id,
                    'status' => 'pending',
                    'billing_owner' => 'laravel',
                    'creation_status' => SubscriptionCreationStatus::Pending,
                    'creation_start_date' => $ends->toDateString(),
                    'next_retry_at' => now(),
                ]);
                $payment->update(['billing_subscription_id' => $subscription->id]);
            }

            $this->access->grant($purchase, $payment, $starts, $ends);
            $payment->update(['confirmed_at' => now()]);
            $purchase->update(['status' => 'paid']);

            return new PaymentSyncResult(WebhookStatus::Verified, $payment->id, subscriptionId: $payment->billing_subscription_id);
        });

        if ($result->subscriptionId !== null && !$this->subscriptions->ensureCreated($result->subscriptionId, route('billing.mollie.webhook'))) {
            return new PaymentSyncResult(WebhookStatus::Retrying, $result->paymentReferenceId, 'setup_pending');
        }

        return $result;
    }

    /** Compare the charge with the price and currency agreed at checkout, even if the plan changed. */
    private function matchesPurchase(Payment $remote, Purchase $purchase): bool
    {
        return $remote->amount->currency === $purchase->currency->value
            && $remote->amount->value === $purchase->price;
    }

    /**
     * Stop before contacting Mollie if the API key is missing or still uses the example prefix.
     * Mollie validates the credentials when it receives the request.
     *
     * @throws ValidationException if the key is empty or starts with `test_xxxxx`
     */
    private function assertConfigured(): void
    {
        if (!config('mollie.key') || str_starts_with(config('mollie.key'), 'test_xxxxx')) {
            throw ValidationException::withMessages(['payment' => 'Mollie checkout is not configured yet.']);
        }
    }
}
