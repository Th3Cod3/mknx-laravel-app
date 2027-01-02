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
use LogicException;
use Mollie\Api\Exceptions\MollieException;
use Mollie\Api\Exceptions\NotFoundException;
use Mollie\Api\Http\Data\Money;
use Mollie\Api\Http\Requests\CreateCustomerRequest;
use Mollie\Api\Http\Requests\CreatePaymentRequest;
use Mollie\Api\Http\Requests\GetPaymentRequest;
use Mollie\Api\MollieApiClient;
use Mollie\Api\Resources\Payment;

class MollieCheckoutService
{
    public function __construct(
        private readonly MollieApiClient $mollie,
        private readonly MemberAccessService $access,
        private readonly CheckoutLifecycle $checkoutLifecycle,
        private readonly MollieSubscriptionService $subscriptions,
    ) {}

    /**
     * Decide where to send the buyer after checking any previous payment attempt.
     *
     * A retry can confirm a one-time payment missed by the webhook and grant access immediately.
     *
     * @throws ValidationException if checkout cannot proceed safely or Mollie is unavailable
     *
     * @return string the local return URL if verification recovered a paid purchase, otherwise Mollie's hosted checkout URL
     *
     * @see ../../../docs/architecture/payment-examples.md#paid-purchase-after-a-missed-webhook
     */
    public function start(Purchase $purchase): string
    {
        try {
            $checkoutId = $purchase->buyerCheckoutId();
            if ($checkoutId === null) {
                throw ValidationException::withMessages(['payment' => 'This purchase has no valid checkout. Contact staff for help.']);
            }

            // Reusing a Mollie payment key requires the same return URL, even after resuming in a different checkout.
            $returnUrl = route('checkout.return', [$checkoutId, $purchase]);
            $verifiedId = $this->verifyOneTimeAttempt($purchase);

            return $this->startCheckout($purchase, $verifiedId, $returnUrl);
        } catch (MollieException) {
            throw ValidationException::withMessages(['payment' => 'Could not reach Mollie. Please try this checkout again later.']);
        }
    }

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
            $person = $recipient ? $this->checkoutLifecycle->lockMember($recipient) : null;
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
            if (!$purchase || !$purchase->isLaravelCheckout() || !$this->matchesPurchase($remote, $purchase)) {
                return new PaymentSyncResult(WebhookStatus::Unmatched, $payment->id, 'purchase_mismatch');
            }

            if ($purchase->kind !== PlanKind::StampCard && (!$person || $person->id !== $purchase->person_id)) {
                return new PaymentSyncResult(WebhookStatus::Unmatched, $payment->id, 'recipient_mismatch');
            }

            $paid = $remote->status === 'paid' && $remote->isPaid();
            if ($purchase->kind === PlanKind::Recurring) {
                $customer = BillingCustomer::query()
                    ->where('billing_origin', 'laravel')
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

            if ($paid && $purchase->kind !== PlanKind::StampCard) {
                $closedCheckout = $purchase->kind === PlanKind::Recurring && $purchase->status !== 'pending';
                if ($closedCheckout || $this->checkoutLifecycle->membershipConflict($person, $purchase->kind) !== null) {
                    $payment->update(['status' => 'requires_review']);
                    if ($purchase->status !== 'paid') {
                        $purchase->update(['status' => 'requires_review']);
                    }
                    Log::warning('Conflicting membership payment requires manual review.', [
                        'purchase_id' => $purchase->id, 'mollie_payment_id' => $paymentId,
                    ]);

                    return new PaymentSyncResult(WebhookStatus::RequiresReview, $payment->id, 'membership_conflict');
                }
            }

            if ($purchase->kind === PlanKind::Recurring
                && in_array($payment->status, CheckoutLifecycle::TERMINAL_FAILURES, true)) {
                return new PaymentSyncResult(WebhookStatus::Ignored, $payment->id, 'closed_attempt');
            }

            $payment->update(['status' => $remote->status]);
            if (!$paid) {
                if (
                    $purchase->kind === PlanKind::Recurring
                    && $purchase->status === 'pending'
                    && in_array($remote->status, CheckoutLifecycle::TERMINAL_FAILURES, true)
                    && !$purchase->payments()
                        ->whereNotIn('status', CheckoutLifecycle::TERMINAL_FAILURES)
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

    /**
     * Verify the latest unresolved one-time payment before starting a replacement transaction.
     *
     * If Mollie reports an expired charge, sync() commits that status even if creating the next
     * payment fails. The caller uses the local reference ID to detect a new attempt from another tab.
     *
     * @return string|null the verified payment reference UUID, or null when no one-time lookup was needed
     */
    private function verifyOneTimeAttempt(Purchase $purchase): ?string
    {
        if (!$purchase->isLaravelCheckout() || $purchase->status !== 'pending' || $purchase->kind === PlanKind::Recurring) {
            return null;
        }

        $attempt = $this->unresolvedAttempt($purchase);
        if (!$attempt) {
            return null;
        }

        if ($purchase->kind === PlanKind::Fixed) {
            $person = $purchase->person ?? throw new LogicException('Purchase is missing its recipient.');
            $conflict = $this->checkoutLifecycle->membershipConflict($person, $purchase->kind);
            if ($conflict !== null) {
                throw ValidationException::withMessages(['payment' => $conflict]);
            }
        }

        if ($attempt->provider !== 'mollie' || $attempt->resource_type !== 'payment'
            || $attempt->status === 'requires_review' || $attempt->billing_subscription_id !== null) {
            throw ValidationException::withMessages(['payment' => 'This payment requires staff review.']);
        }

        $result = $this->sync($attempt->provider_resource_id);
        if ($result->status !== WebhookStatus::Verified || $result->paymentReferenceId !== $attempt->id) {
            throw ValidationException::withMessages(['payment' => 'Could not verify the previous payment. Try again later or contact staff.']);
        }

        return $attempt->id;
    }

    /**
     * Lock the member and purchase before deciding whether checkout can still proceed.
     *
     * When all recurring attempts have closed, return null from the transaction so the purchase
     * closure commits before the validation error tells the buyer to select a plan again.
     */
    private function startCheckout(Purchase $purchase, ?string $verifiedId, string $returnUrl): string
    {
        $url = DB::transaction(function () use ($purchase, $verifiedId, $returnUrl): ?string {
            $person = $this->checkoutLifecycle->lockMember($purchase->person_id);
            $purchase = Purchase::query()
                ->lockForUpdate()
                ->findOrFail($purchase->id);
            if ($purchase->status === 'paid' && $verifiedId !== null) {
                return $returnUrl;
            }

            $conflict = $this->checkoutLifecycle->membershipConflict($person, $purchase->kind);
            if ($conflict !== null) {
                throw ValidationException::withMessages(['payment' => $conflict]);
            }

            if ($purchase->status !== 'pending') {
                throw ValidationException::withMessages(['payment' => 'This checkout is no longer available. Contact staff for help.']);
            }

            if ($purchase->kind !== PlanKind::Recurring) {
                return $this->startPayment($purchase, $returnUrl, $verifiedId);
            }

            $hasOtherCheckout = Purchase::query()
                ->where('person_id', $person->id)
                ->where('kind', PlanKind::Recurring)
                ->where('id', '!=', $purchase->id)
                ->whereIn('status', ['pending', 'requires_review'])
                ->exists();
            if ($hasOtherCheckout) {
                throw ValidationException::withMessages(['payment' => 'This checkout is no longer available. Contact staff for help.']);
            }

            if ($purchase->isLaravelCheckout() && $this->checkoutLifecycle->closeUnpaid($purchase, false)) {
                return null;
            }

            return $this->startPayment($purchase, $returnUrl);
        });

        return $url ?? throw ValidationException::withMessages(['payment' => 'This payment has closed. Select your plan again.']);
    }

    /** A missing checkout link alone cannot justify a replacement. Skip only failed, expired or canceled attempts. */
    private function unresolvedAttempt(Purchase $purchase): ?PaymentReference
    {
        return $purchase->payments()
            ->whereNotIn('status', CheckoutLifecycle::TERMINAL_FAILURES)
            ->latest()
            ->first();
    }

    /**
     * Reuse an open HTTPS link or create a payment while the caller holds the checkout locks.
     *
     * For one-time purchases, only the attempt identified by $verifiedId may be reused.
     * Recurring checkout checks every reference in CheckoutLifecycle::closeUnpaid() first.
     *
     * The saved attempt count distinguishes a replacement from a retry after a lost response.
     * Until a reference is saved, retrying the same request sends the same idempotency key.
     *
     * @see ../../../docs/architecture/payment-examples.md#lost-payment-creation-response
     */
    private function startPayment(Purchase $purchase, string $returnUrl, ?string $verifiedId = null): string
    {
        if (!$purchase->isLaravelCheckout()) {
            throw ValidationException::withMessages(['payment' => 'This purchase was imported from WordPress and cannot be paid again here.']);
        }

        $this->assertConfigured();
        $existing = $this->unresolvedAttempt($purchase);
        if ($existing) {
            if ($purchase->kind !== PlanKind::Recurring && $existing->id !== $verifiedId) {
                throw ValidationException::withMessages(['payment' => 'Another payment has started. Please refresh this checkout.']);
            }

            if ($existing->status !== 'open' || !$existing->checkout_url || !str_starts_with($existing->checkout_url, 'https://')) {
                throw ValidationException::withMessages(['payment' => 'A payment is already being processed. Wait for confirmation.']);
            }

            return $existing->checkout_url;
        }

        $person = $purchase->person ?? throw new LogicException('Purchase is missing its recipient.');
        $customer = null;
        if ($purchase->kind === PlanKind::Recurring) {
            $customer = BillingCustomer::query()
                ->where('billing_origin', 'laravel')
                ->firstWhere('payer_user_id', $purchase->buyer_user_id);
            if (!$customer) {
                $buyer = $purchase->buyer ?? throw new LogicException('Purchase is missing its payer.');
                $remote = $this->mollie->setIdempotencyKey('gym-customer-' . $buyer->id)
                    ->send(new CreateCustomerRequest($buyer->name, $buyer->email));
                $customer = BillingCustomer::query()->firstOrCreate([
                    'payer_user_id' => $buyer->id,
                    'provider_customer_id' => $remote->id,
                    'billing_origin' => 'laravel',
                ]);
            }
        }

        $remote = $this->mollie->setIdempotencyKey('gym-payment-' . $purchase->id . '-' . $purchase->payments()->count())
            ->send(new CreatePaymentRequest(
                description: $purchase->plan_name . ' — ' . $person->name,
                amount: $this->money($purchase),
                redirectUrl: $returnUrl,
                webhookUrl: route('billing.mollie.webhook'),
                metadata: ['purchase_id' => $purchase->id],
                sequenceType: $customer ? 'first' : null,
                customerId: $customer?->provider_customer_id,
            ));

        $checkoutUrl = $remote->getCheckoutUrl();
        if (!$checkoutUrl || !str_starts_with($checkoutUrl, 'https://')) {
            throw ValidationException::withMessages(['payment' => 'Mollie did not provide a valid checkout link.']);
        }

        $purchase->payments()->create([
            'provider' => 'mollie',
            'resource_type' => 'payment',
            'provider_resource_id' => $remote->id,
            'checkout_url' => $checkoutUrl,
            'status' => $remote->status,
        ]);

        return $checkoutUrl;
    }

    /** Compare the charge with the price and currency agreed at checkout, even if the plan changed. */
    private function matchesPurchase(Payment $remote, Purchase $purchase): bool
    {
        return $remote->amount->currency === $purchase->currency->value
            && $remote->amount->value === $purchase->price;
    }

    private function money(Purchase $purchase): Money
    {
        return new Money($purchase->currency->value, $purchase->price);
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
