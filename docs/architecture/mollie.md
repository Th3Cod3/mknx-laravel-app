# Mollie payment webhooks

## Which ID do I need?

If a guardian pays for two children, both purchases can share one payer. Start with the payment ID
and follow the saved purchase to the child receiving access.

| Identifier | What it identifies | Local field |
| --- | --- | --- |
| Purchase UUID | The agreed terms for one member | `purchases.id` |
| Customer (`cst_…`) | The payer’s billing profile | `billing_customers.provider_customer_id` |
| Payment (`tr_…`) | One attempt, including an expired or unpaid attempt | `payment_references.provider_resource_id` |
| Subscription (`sub_…`) | The schedule for future charges | `billing_subscriptions.provider_subscription_id` |
| Delivery UUID | One incoming webhook, shared by worker retries | `webhook_requests.id` |

In the Mollie Dashboard, search by date and amount and open the payment details to find `tr_…`.
In Laravel, find the payment references for the `purchase_id` and match `provider_resource_id`
to that value. The row’s own `id` links the payment to its access grant. Check `confirmed_at` to
see whether Laravel confirmed that attempt.

See [what to check after the first payment][first-payment].

## What does the webhook contain?

A [classic Mollie webhook][1] sends a payment ID to the configured URL. For example:

```http
POST /billing/mollie/webhook HTTP/1.1
Content-Type: application/x-www-form-urlencoded

id=tr_7UhSN1zuXS
```

**The entire body is `id=tr_7UhSN1zuXS`.** There is no event type, status, amount, payer,
purchase ID or subscription ID in the body. The [queued listener][verification-stack] uses
[Get payment][2] to read the current details from Mollie.

| What triggered the notification? | What Laravel can learn after fetching the payment |
| --- | --- |
| One-time payment or first subscription payment | Laravel looks for a saved payment reference. Laravel compares the charge with the purchase and checks the payer’s Mollie customer for a first subscription payment. |
| Subscription renewal | Mollie creates a new payment. Its `tr_…` ID can be unknown locally. The worker recognizes `subscriptionId` and skips renewal processing. |
| Status change, refund or chargeback on an existing payment | Mollie can send the same payment ID again. The body alone cannot distinguish a duplicate delivery from a new change. |

[Subscription webhooks][3] report individual payments. Mollie does not send a classic notification
for a change to the subscription’s own status. A renewal therefore arrives with a payment ID,
even when Laravel already knows the `sub_…` ID.

Laravel keeps payment references and confirmation results. It does not archive each raw delivery
or the full API response. If two notifications arrive before the worker runs, both lookups may see
the same latest state. The payment record cannot reconstruct every intermediate change.

## Which webhook format does MKNX use?

**MKNX uses [classic webhooks][1].** Anyone can submit a payment ID. `MolliePaymentWebhookReceived`
passes the local delivery UUID to the worker, which reads the payment ID from the saved request.
The event alone proves neither the sender nor the payment status.

**[Next-gen webhooks][4] are optional and currently unused.** The Dashboard or Webhooks API lets us
subscribe to [events][5] such as `payment.paid` and `payment.failed`. Mollie sends signed JSON with
an event ID, event type, resource ID and, optionally, a snapshot of the resource. A separate endpoint
would verify `X-Mollie-Signature` against the raw body and use `entityId` to look up the payment.

## Webhook request log

The [webhook tracking middleware][webhook-tracking] follows each `POST /billing/mollie/webhook`
from arrival through the HTTP response. Laravel saves each accepted delivery as a
[webhook request (WebhookRequest.php)][webhook-model].

Search by `resource_id` for a payment, or by `ip_address` and `received_at` to investigate invalid
requests. The address comes from Laravel’s trusted proxy configuration. It cannot prove who sent a request.
Use reverse proxy logs for requests to other paths. Throttled requests are sampled once per IP per minute.

| What to check | How to read it |
| --- | --- |
| `http_status`, `duration_ms` | The HTTP response and time spent handling the request. A `200` can precede a provider `not_found` result. |
| `processing_status`, `attempts` | A queued job moves through `processing` and may be `retrying`. Worker retries update the same record; a new delivery creates another. |
| `failure_reason`, `processed_at` | A short reason code and completion time. Check `invalid`, `unmatched`, `failed` and `requires_review` separately. |
| `payment_reference_id` | Follow the local payment link when available. `verified` means the charge was checked, including unpaid charges. Check `confirmed_at` and the grant for access. `duplicate` means an existing payment was already handled. |

The log stores no raw payload, headers or exception messages. Classic requests have no signature or
event ID. Laravel returns `500` if it cannot save a valid delivery or dispatch verification, allowing
Mollie to retry. After `200 OK`, the queue handles failures. Response metadata and outcome updates
are best effort. Keep database access restricted. Delivery metadata, including IP addresses, has no
automatic expiry. Deleting a delivery prevents queued jobs and retries from retrieving its payment ID.

## Which Mollie API endpoints does Laravel call?

These paths are relative to `https://api.mollie.com/v2`. Use Mollie IDs in the URL.

| Operation | Method and path | Purpose |
| --- | --- | --- |
| [Get payment][2] | `GET /payments/{paymentId}` | Verify the latest status and payment details. |
| [Create subscription][6] | `POST /customers/{customerId}/subscriptions` | Schedule future charges after the first paid period is committed. |
| [List customer subscriptions][7] | `GET /customers/{customerId}/subscriptions` | Look for `metadata.purchase_id` across pages during [setup recovery][recovery]. |

The [create subscription response][6] can include `nextPaymentDate`. During recovery, Laravel
reads the same field from the matching schedule in the customer's subscription list. The
[first charge rules][first-date-check] apply in both cases. A scheduled date does not confirm payment.

[1]: https://docs.mollie.com/reference/webhooks
[verification-stack]: payment-workflow.md#payment-verification-call-stack
[2]: https://docs.mollie.com/reference/get-payment
[3]: https://docs.mollie.com/docs/recurring-payments#how-do-webhooks-for-subscriptions-work
[4]: https://docs.mollie.com/reference/webhooks-new
[5]: https://docs.mollie.com/reference/payments-api-webhooks
[webhook-tracking]: payment-workflow.md#webhook-request-tracking
[webhook-model]: ../../app/Models/Billing/WebhookRequest.php
[first-payment]: ../features/subscriptions.md
[recovery]: payment-workflow.md#recovering-subscription-creation
[first-date-check]: payment-workflow.md#checking-the-first-scheduled-charge
[6]: https://docs.mollie.com/reference/create-subscription
[7]: https://docs.mollie.com/reference/list-subscriptions
