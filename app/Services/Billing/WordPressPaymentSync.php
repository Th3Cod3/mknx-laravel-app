<?php

namespace App\Services\Billing;

use App\Models\Billing\BillingSubscription;
use App\Models\Billing\PaymentReference;
use App\Models\Members\AccessGrant;
use App\Models\Memberships\Purchase;
use App\Services\Members\MemberAccessService;
use Illuminate\Support\Carbon;
use Mollie\Api\Http\Requests\GetPaginatedSubscriptionPaymentsRequest;
use Mollie\Api\Http\Requests\GetPaymentRequest;
use Mollie\Api\MollieApiClient;
use Mollie\Api\Resources\Payment;
use Mollie\Api\Resources\PaymentCollection;
use UnexpectedValueException;

class WordPressPaymentSync
{
    public function __construct(private readonly MemberAccessService $access) {}

    /**
     * Verify a WordPress subscription's live Mollie payments without saving changes.
     * Check every page of renewals and fetch missing imported payments separately,
     * including the first mandate payment that predates the subscription.
     *
     * @throws UnexpectedValueException if the history is incomplete or a payment fails verification
     *
     * @return array<string, Payment> verified payments keyed by Mollie payment ID
     */
    public function fetch(MollieApiClient $client, BillingSubscription $subscription): array
    {
        $customer = $subscription->customer?->provider_customer_id;
        $id = $subscription->provider_subscription_id;
        $purchase = $subscription->purchase;
        if (!$customer || !$id || !$purchase || $subscription->billing_owner !== 'wordpress'
            || $purchase->billing_origin !== 'wordpress') {
            throw new UnexpectedValueException('Missing WordPress billing references.');
        }
        $page = $client->send(new GetPaginatedSubscriptionPaymentsRequest($customer, $id, limit: 250));
        $payments = [];
        for ($number = 1; $page !== null; $number++) {
            if (!$page instanceof PaymentCollection || $number > 20) {
                throw new UnexpectedValueException('Incomplete subscription payment history.');
            }
            foreach ($page as $payment) {
                if (!$payment instanceof Payment || $payment->subscriptionId !== $id || isset($payments[$payment->id])) {
                    throw new UnexpectedValueException('Unexpected subscription payment.');
                }
                $payments[$payment->id] = $payment;
            }
            $page = $page->next();
        }

        // The initial mandate payment predates the subscription and is absent from its renewals.
        foreach ($purchase->payments()->get() as $reference) {
            $key = $reference->provider_resource_id;
            if (isset($payments[$key])) {
                continue;
            }
            if ($reference->provider !== 'mollie' || !preg_match('/\Atr_[a-zA-Z0-9_-]+\z/', $key)) {
                throw new UnexpectedValueException('Unsupported payment reference.');
            }
            $payment = $client->send(new GetPaymentRequest($key));
            if (!$payment instanceof Payment || $payment->id !== $key
                || ($payment->subscriptionId !== $id
                    && !($payment->subscriptionId === null && $payment->sequenceType === 'first'))) {
                throw new UnexpectedValueException('Unexpected first payment.');
            }
            $payments[$key] = $payment;
        }
        foreach ($payments as $payment) {
            if ($payment->mode !== 'live' || $payment->customerId !== $customer
                || !preg_match('/\Atr_[a-zA-Z0-9_-]+\z/', $payment->id)
                || ($payment->amount->currency ?? null) !== $purchase->currency->value
                || ($payment->amount->value ?? null) !== $purchase->price
                || !$payment->createdAt || ($payment->status === 'paid' && !$payment->paidAt)
                || !in_array($payment->status, [
                    'open',
                    'pending',
                    'authorized',
                    'paid',
                    'failed',
                    'expired',
                    'canceled',
                ], true)) {
                throw new UnexpectedValueException('Payment identity, amount or status requires review.');
            }
        }

        return $payments;
    }

    /**
     * Save only inside the subscription transaction, after rechecking ownership under lock.
     *
     * @param array<string, Payment> $payments
     */
    public function save(BillingSubscription $subscription, Purchase $purchase, array $payments): void
    {
        foreach ($payments as $id => $payment) {
            $reference = PaymentReference::query()
                ->where('provider', 'mollie')
                ->where('provider_resource_id', $id)
                ->lockForUpdate()
                ->first();
            if ($reference && ($reference->purchase_id !== $purchase->id
                || $reference->billing_subscription_id !== $subscription->id
                || $reference->resource_type !== 'payment' || $reference->provider_resource_id !== $id)) {
                throw new UnexpectedValueException('Payment already belongs to another purchase.');
            }
            $created = Carbon::parse($payment->createdAt)->utc();
            if (!$reference) {
                $reference = new PaymentReference([
                    'purchase_id' => $purchase->id,
                    'billing_subscription_id' => $subscription->id,
                    'provider' => 'mollie',
                    'resource_type' => 'payment',
                    'provider_resource_id' => $id,
                ]);
                $reference->setCreatedAt($created);
            }
            $status = match (true) {
                $payment->hasChargebacks() || (float) ($payment->amountChargedBack->value ?? 0) > 0 => 'charged_back',
                $payment->hasRefunds() || (float) ($payment->amountRefunded->value ?? 0) > 0 => 'refunded',
                default => $payment->status,
            };
            $reference->status = $status;
            $reference->confirmed_at = $status === 'paid' ? Carbon::parse($payment->paidAt)->utc()->toImmutable() : null;
            $reference->saveQuietly();
            $grant = AccessGrant::query()->where('payment_reference_id', $reference->id)->lockForUpdate()->first();
            if ($grant && ($grant->access_hold === null || $grant->purchase_id !== $purchase->id
                || $grant->person_id !== $purchase->person_id)) {
                throw new UnexpectedValueException('Existing training access requires review.');
            }
            if (!$grant && !in_array($status, ['paid', 'refunded', 'charged_back'], true)) {
                continue;
            }
            $grant ??= new AccessGrant([
                'payment_reference_id' => $reference->id,
                'person_id' => $purchase->person_id,
                'purchase_id' => $purchase->id,
                'kind' => $purchase->kind,
            ]);
            $start = $status === 'paid' ? Carbon::parse($payment->paidAt)->utc() : $created;
            $grant->starts_at = $start->toImmutable();
            $grant->ends_at = $this->access->periodEnd($start, $purchase)->utc()->toImmutable();
            $grant->access_hold = in_array($status, ['charged_back', 'refunded'], true) ? $status : 'pending_verification';
            $grant->saveQuietly();
        }
    }
}
