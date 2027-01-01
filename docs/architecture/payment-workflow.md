# Hosted checkout and Mollie payment verification

## Where to start

**New to checkout?** Start with [a successful one-time payment][examples]. Each of the seven
examples pairs a decision diagram with the calls to Mollie, the records that change and a regression test.

**Tracing a buyer’s action?** Start with the matching method in [PaymentController.php][payment-controller].

- **Open the payment screen** → `GET /checkout/{checkout}/purchases/{purchase}/pay` → `pay()`.
  Check [who can see the purchase and which price appears][hosted-guide].
- **Continue to secure payment** → `POST /checkout/{checkout}/purchases/{purchase}/pay` → `begin()`.
  Use the [payment status table][retry-guide] to see whether Laravel reuses a link, starts a new payment or waits.
- **Cancel unpaid checkout** → `DELETE /checkout/{checkout}/purchases/{purchase}/pay` → `cancel()`.
  Check [when Mollie must confirm cancellation before the buyer can switch plans][cancel-guide].
- **Return from Mollie** → `GET /checkout/{checkout}/purchases/{purchase}/return` → `complete()`.
  See [what Laravel must verify before granting access][paid-guide].

**Investigating a payment?**

- **Mollie shows paid but access is missing.** Do not pay again. [Trace the payment ID through the queue][delayed-guide].
- **Checkout says “This payment requires staff review.”** [Check which payment records block both retry and cancellation][retry-guide].
- **Mollie sent a webhook.** Start at `POST /billing/mollie/webhook`. [Check delivery][webhook-tracking],
  then [follow verification through to the access grant][verification-guide]. A `200 OK` confirms receipt only.
- **A request ran twice.** For payment creation, check [which request key Laravel reuses][checkout-keys].
  For repeated confirmations, see [what prevents a second access grant][locks-guide].
- **A request failed.** Check [who retries it and when retries stop][retries].
- **The first payment succeeded but renewals look wrong.** [Check the first charge date][first-date-check]
  or [find out whether Mollie created a schedule after a timeout][setup-recovery].

[hosted-guide]: #hosted-payment-attempts
[delayed-guide]: #how-to-investigate-a-delayed-confirmation
[retry-guide]: #when-can-the-payer-try-checkout-again
[verification-guide]: #payment-verification-call-stack
[examples]: payment-examples.md
[expired-example]: payment-examples.md#expired-payment-after-a-missed-webhook
[paid-example]: payment-examples.md#paid-purchase-after-a-missed-webhook
[lost-example]: payment-examples.md#lost-payment-creation-response
[order-example]: payment-examples.md#browser-return-or-webhook-first
[cancel-example]: payment-examples.md#cancel-an-open-recurring-checkout
[review-example]: payment-examples.md#ineligible-payment-reference
[cancel-guide]: #cancel-an-unpaid-recurring-checkout
[paid-guide]: #what-counts-as-paid
[locks-guide]: #transactions-and-locking
[webhook-tracking]: #webhook-request-tracking

## What happens at checkout

1. The buyer opens `/checkout/start?plan_id=…` for a published plan. For signed-out buyers, Laravel
   remembers the checkout URL and sends them to registration. They can also sign in to continue. The checkout page
   and submit action require a verified account.
2. The buyer reviews the plan and its terms, chooses the recipients if it is a kids plan, and submits. Laravel
   validates the selection and copies the plan's price, currency, terms, and access rules into each purchase. This
   snapshot preserves the original checkout terms.
3. For one purchase, Laravel sends the buyer straight to Mollie hosted checkout. For multiple purchases, Laravel
   shows a payment screen for the first child. After confirmation it continues in the saved order, skipping paid
   and closed purchases. Payments are separate even when the payer is the same.
4. Mollie's webhook and the buyer's return page can both trigger a status check. Laravel retrieves the status from
   Mollie before it grants access. Returning from Mollie alone does not confirm payment.

### Changed terms, retries and multiple tabs

The review page includes a server signature covering the plan ID, kind, audience, price, currency, interval,
duration, visits, weekly limit and terms. Laravel checks it under a shared plan lock before saving anything.
If the agreement changes, the buyer must review it and accept again. The form keeps entered child details.
A description edit alone does not require new consent. Existing purchases keep their agreed terms.

The buyer and submission token identify a saved checkout. Each new purchase stores its checkout and
position. Reusing the token with a different plan or recipient selection fails. An identical retry
never creates another purchase or child.

Every payment screen, payment start, cancellation and browser return requires both IDs in the URL,
including for one purchase. Laravel resolves the purchase through the checkout. Missing or unrelated
IDs return `404`. A signed-in, verified buyer who does not own both records receives `403`.

A resumed subscription keeps its original checkout and Mollie return URL. A single resumed payment
opens directly. When a selection includes several recipients and any payment was resumed, the buyer
can review all pending payments on the dashboard. Retrying a submission that reused a purchase also
opens the dashboard. After payment, Laravel offers the next pending purchase from the same original
checkout in order, or returns to the dashboard if none remain.
Cancellation preserves the links. A purchase without a valid original checkout cannot start payment.

## Endpoints

| Endpoint | Who calls it | What it does |
| --- | --- | --- |
| `GET /membership` and `GET /membership?category=…` | Anyone | Shows the categories or available plans in a category. |
| `GET /checkout/start?plan_id=…` | Anyone | Validates the selected published plan and sends the buyer to checkout or account creation. |
| `GET /checkout?plan_id=…` | Verified buyer | Shows the plan, terms, and any children the buyer can select. |
| `POST /checkout` | Verified buyer | Records acceptance and creates or reuses a purchase for each recipient. Starts payment or opens the first payment screen. |
| `GET /checkout/{checkout}/purchases/{purchase}/pay` | Verified owner of the purchase | Shows the payment screen. An already paid purchase goes to the return route. Other closed purchases go to the dashboard. |
| `POST /checkout/{checkout}/purchases/{purchase}/pay` | Verified owner of the purchase | Starts or resumes Mollie checkout. Returns `409 Conflict` unless the purchase is pending. |
| `DELETE /checkout/{checkout}/purchases/{purchase}/pay` | Verified owner of the purchase | Cancels an unpaid recurring checkout after checking any payment attempts. Success redirects to `/membership`. |
| `GET /checkout/{checkout}/purchases/{purchase}/return` | Verified owner of the purchase | Checks the latest unresolved attempt only while the purchase is pending. After confirmation, continues the original checkout or returns to the dashboard. |

## Checkout sequence

This example follows a verified buyer starting a new recurring payment. Each endpoint has its own column.
For payment and return URLs, `…` stands for `/checkout/{checkout}/purchases/{purchase}`.

```mermaid
flowchart TD
    accTitle: From accepting terms to paid access
    accDescr: A failed checkout can be retried. After payment, Laravel verifies the charge before granting access and arranging renewals.
    selectPlan["Choose a plan and accept terms"] --> count{"Multiple purchases?"}
    count -->|Yes| screen["Review each payment"] --> create["Start hosted payment"]
    count -->|No| create
    create -->|Provider error| failed["Checkout failed: retry later"]
    create -->|Link ready| pay["Pay at Mollie"]
    pay --> verify{"Webhook or return confirms an eligible first payment?"}
    verify -->|No| wait["Wait for confirmation or review"]
    verify -->|Yes| grant["Save access and pending subscription"]
    grant --> schedule["Request the renewal schedule"]
    classDef request fill:transparent,stroke:#3b82f6,stroke-width:3px
    classDef work fill:transparent,stroke:#8b5cf6,stroke-width:3px
    class selectPlan,screen,pay request
    class count,create,verify,schedule work
    style grant fill:transparent,stroke:#16a34a,stroke-width:3px
    style failed fill:transparent,stroke:#ef4444,stroke-width:3px
    style wait fill:transparent,stroke:#d97706,stroke-width:3px
```

```mermaid
sequenceDiagram
    accTitle: From plan selection to the first period of training access
    accDescr: The webhook verifies payment independently. The browser checks a pending purchase and skips a confirmed one.
    actor Payer
    participant Start as GET<br/>/checkout/start
    participant Review as GET<br/>/checkout
    participant Store as POST<br/>/checkout
    participant Pay as GET<br/>…/pay
    participant Begin as POST<br/>…/pay
    participant Return as GET<br/>…/return
    participant Hook as POST<br/>/billing/mollie/webhook
    participant Service as Laravel<br/>payment service
    participant Mollie

    rect rgba(59, 130, 246, 0.15)
        Payer->>Start: Choose plan
        Start-->>Payer: Redirect
        Payer->>Review: Open checkout
        Review-->>Payer: Show plan, price and terms
        Payer->>Store: Select members and accept terms
        Store->>Store: Check the signed terms under lock
        break Agreement changed
            Store-->>Payer: Review the updated terms and accept again
        end
        Store->>Store: Save new purchases in order and keep resumed purchases in their original checkout
        alt One purchase
            Store->>Service: Start payment directly
        else Multiple purchases
            Store-->>Payer: Redirect to the first purchase
            Payer->>Pay: Open payment page
            Pay-->>Payer: Show member and amount
            Payer->>Begin: Continue to payment
            Begin->>Service: Start this member's payment
        end
    end
    rect rgba(139, 92, 246, 0.15)
        Service->>Mollie: Create customer if needed
        Service->>Mollie: Start first payment
    end
    break Customer or payment creation fails
        rect rgba(239, 68, 68, 0.15)
            Service-->>Payer: Show retry instructions
        end
    end
    rect rgba(59, 130, 246, 0.15)
        Mollie-->>Service: Payment ID and checkout URL
        Service->>Service: Save payment reference
        Service-->>Payer: Redirect to hosted checkout
        Payer->>Mollie: Pay and authorize future charges
    end

    rect rgba(139, 92, 246, 0.15)
        Note over Return,Mollie: Either path can run first. Both can run for the same payment.
        par Mollie sends a webhook
            Mollie->>Hook: Payment ID
            Hook--)Service: Queue verification
            Hook-->>Mollie: 200 OK
        and Payer returns to the site
            Payer->>Return: Open the purchase return URL
            opt Purchase still pending with an unresolved attempt
                Return->>Service: Verify the latest unresolved payment
            end
        end
        Service->>Mollie: Fetch payment by ID
        Mollie-->>Service: Status, amount, currency and customer
    end

    alt Matching paid first charge and eligible purchase
        rect rgba(22, 163, 74, 0.15)
            Service->>Service: Commit confirmation, access and pending subscription
        end
        rect rgba(139, 92, 246, 0.15)
            Service->>Mollie: Create subscription
            Mollie-->>Service: Subscription ID, status and optional nextPaymentDate
            Service->>Service: Check the first charge date and save the setup outcome
        end
    else Payment still processing or flagged for review
        rect rgba(217, 119, 6, 0.15)
            Service->>Service: Keep the payment status without granting access
        end
    end
```

## Hosted payment attempts

The [routes (web.php)][payment-routes] require a verified account. [PaymentController.php][payment-controller]
checks the buyer on all four routes. A different signed-in buyer gets `403 Forbidden`, even if they know
the purchase UUID. [Payment.vue][payment-page] displays the recipient, saved price and billing interval.
The server takes the amount and currency from the purchase. The browser cannot override them.

### One-time checkout after a missed webhook

The same local `open` status can lead to different outcomes. Compare [replacing an expired
payment][expired-example] with [confirming an existing paid charge][paid-example]. If Laravel
never received the original payment ID, follow [the lost response example][lost-example].

In [MollieCheckoutService.php][mollie-checkout-service], `verifyOneTimeAttempt()` calls `sync()`
before the transaction that starts a replacement. If creation fails, the old attempt stays closed.
`startCheckout()` locks the member and purchase, then rechecks the purchase status. If another tab
started a different attempt, the buyer must refresh before using its link.

On return, a provider exception leaves the pending purchase available for webhook verification.
The browser shows the saved outcome after refreshing the purchase. A confirmed purchase skips
the lookup, even if subscription setup still needs [recovery][setup-recovery]. See
[what changes when the webhook worker finishes first][order-example].

### Cancel an unpaid recurring checkout

[CheckoutLifecycle.php][checkout-lifecycle] locks the member and checks that the purchase is still
pending and has no subscription. With no attempts, it can cancel immediately. For an unresolved
attempt it checks the payment ID, amount, currency and payer’s Mollie customer. It rejects paid
charges and subscription payments. Only an open, cancelable first payment gets a cancellation request.
Laravel checks the response again and releases the checkout only after all attempts have failed,
expired or been canceled. If verification fails, the checkout stays reserved.

Compare [canceling a valid open payment][cancel-example] with [a payment reference that
blocks the request before Laravel contacts Mollie][review-example].
See the [checkout regression tests (HostedPaymentTest.php)][hosted-tests] and
[cancellation tests (RecurringCheckoutTest.php)][recurring-tests].

## Webhook request tracking

`POST /billing/mollie/webhook` is the only endpoint that uses the [tracking middleware (LogMollieWebhook.php)][webhook-middleware].
It starts a timer and prepares an unsaved [delivery record (WebhookRequest.php)][webhook-model] before calling `$next($request)`.
The middleware knows the provider is Mollie. It reads the method, source IP and matched route name
(`billing.mollie.webhook`) from the request and records the arrival time. For an unnamed route it
uses the route template, keeping parameter values and query strings out of the endpoint field.

**Why capture this before the controller?** Laravel can reject the request during throttling or
validation. The controller never sees those requests. The [middleware priority list (app.php)][middleware-priority]
controls the order in which Laravel runs middleware already assigned to a route.
`prependToPriorityList(ThrottleRequests::class, LogMollieWebhook::class)` puts the logger before
the throttle. When the throttle returns `429`, control returns to the logger, which can record it.
Other endpoints keep their existing middleware.

The middleware shares the delivery object through `$request->attributes` under `WebhookRequest::class`.
[WebhookLog::store() (WebhookLog.php)][webhook-service] retrieves that same object and saves it with the validated
payment ID. The sender cannot supply the delivery object through the request body.

```mermaid
flowchart TD
    accTitle: Webhook tracking stages
    accDescr: Rejected requests and failed dispatches stop here. After dispatch, HTTP acceptance and worker verification proceed independently.
    receive["Receive and validate"] --> save["Save and dispatch"]
    receive --> reject["Rejected or failed: 422, 429 or 500"]
    save --> reject
    save --> accepted["Accepted: 200"]
    save --> worker["Worker verifies payment"]
    style receive fill:transparent,stroke:#3b82f6,stroke-width:3px
    style reject fill:transparent,stroke:#ef4444,stroke-width:3px
    style save fill:transparent,stroke:#8b5cf6,stroke-width:3px
    style accepted fill:transparent,stroke:#16a34a,stroke-width:3px
    style worker fill:transparent,stroke:#8b5cf6,stroke-width:3px
```

```mermaid
sequenceDiagram
    accTitle: Tracking a Mollie webhook delivery
    accDescr: The middleware records rejections and HTTP responses. The queue worker updates the saved delivery by UUID.
    participant M as Sender
    participant L as LogMollieWebhook
    participant R as Throttle and validation
    participant C as Controller
    participant D as webhook_requests
    participant Q as Queue and worker

    rect rgba(59, 130, 246, 0.15)
        M->>L: POST payment ID
        L->>L: Start timer and attach unsaved delivery
        L->>R: Continue request
    end
    alt Rate limit exceeded
        rect rgba(239, 68, 68, 0.15)
            R-->>L: 429
            L->>D: Sample rate_limited once per IP per minute
            L-->>M: 429 Too Many Requests
        end
    else Invalid ID and JSON response requested
        rect rgba(239, 68, 68, 0.15)
            R-->>L: 422
            L->>D: Save invalid delivery without payment ID
            L-->>M: 422 Unprocessable Content
        end
    else Valid ID
        rect rgba(139, 92, 246, 0.15)
            R->>C: Pass validated request
            C->>D: Save queued delivery with payment ID
        end
        alt Save fails
            rect rgba(239, 68, 68, 0.15)
                C-->>L: 500 without dispatch
                L-->>M: 500 Internal Server Error
            end
        else Save succeeds
            rect rgba(139, 92, 246, 0.15)
                D-->>C: Delivery UUID
                C->>Q: Dispatch with UUID
            end
            alt Dispatch fails
                rect rgba(239, 68, 68, 0.15)
                    C-->>L: 500
                    L->>D: Record 500 and mark queued row failed
                    L-->>M: 500 Internal Server Error
                end
            else Dispatch succeeds
                par HTTP response
                    rect rgba(22, 163, 74, 0.15)
                        C-->>L: 200
                        L->>D: Save HTTP status and duration
                        L-->>M: 200 OK
                    end
                and Asynchronous verification
                    rect rgba(139, 92, 246, 0.15)
                        Q->>D: Load payment ID and count attempt
                        Q->>D: Update same UUID with verification outcome
                    end
                end
            end
        end
    end
```

When `$next` returns, `WebhookLog::response()` records the HTTP status and elapsed milliseconds.
Rejected requests never reach the [controller (MollieWebhookController.php)][mollie-webhook-controller], so the middleware saves
their records at this point. Sampling repeated `429` responses limits database writes during a burst.
Validation failures can also redirect when the sender does not request JSON. The log preserves the
actual HTTP status and marks the delivery `invalid`.

The controller saves the [webhook delivery (WebhookRequest.php)][webhook-model] before dispatching verification.
A fast worker may finish before the middleware records the response, so the middleware
writes only changed fields. On `500` it marks a dispatch failure only if the row is still `queued`.

**A `200` means Laravel accepted the delivery.** The [listener (ReconcileMolliePayment.php)][payment-listener] can still record
`not_found` after checking Mollie. Worker retries increment `attempts` on the same UUID. A new POST
from Mollie creates a new delivery even when the payment ID is unchanged. See [who retries what][retries]
and [how to read the webhook request log][webhook-log].

## Payment verification call stack

With an asynchronous queue, the HTTP request and the worker run separately:

1. **Receive the payment ID.** `POST /billing/mollie/webhook` applies `throttle:60,1`.
   The [form request (MollieWebhookRequest.php)][webhook-request] checks that `id` is a string starting with `tr_`, with
   allowed characters and a maximum length of 100. Invalid IDs stop before dispatch.
   See the [exact request body][webhook-body].
2. **Queue verification.** The [controller (MollieWebhookController.php)][mollie-webhook-controller] saves the validated payment ID
   and dispatches [MolliePaymentWebhookReceived.php][webhook-event] with only the delivery UUID. Because
   [ReconcileMolliePayment.php][payment-listener] implements `ShouldQueue`, Laravel creates a
   `CallQueuedListener` job for it. The controller returns `200 OK` after dispatch or `500` if
   persistence or dispatch fails.
3. **Fetch the current payment.** The worker reads the payment ID from the delivery record and calls
   `MollieCheckoutService::sync(paymentId)`. The service requests `GET /v2/payments/{id}` using
   the server’s Mollie credentials and checks the returned ID. Anyone can submit a well-formed
   ID to the public endpoint. Only verified provider data can lead to access.
4. **Match the payment.** [MollieCheckoutService.php][mollie-checkout-service] verifies one-time and first
   subscription payments against the local purchase. A confirmed payment cannot grant access twice.
   A repeated first payment can resume unfinished subscription setup.

An asynchronous [queue connection (queue.php)][queue-config] needs a running worker. With `QUEUE_CONNECTION=sync`,
the listener runs during dispatch, before the controller responds. There are no delayed retries in that mode.

For a verified first subscription payment, **the member keeps the paid period even if scheduling
future charges fails**. Laravel commits the grant before it asks Mollie to create the subscription.
If setup is incomplete, see [recovering subscription creation][setup-recovery].

```mermaid
flowchart TD
    accTitle: From first payment to recurring charges
    accDescr: Laravel verifies the payment and commits access before scheduling future charges. Interrupted setup leaves the paid period intact.
    receive["Save the webhook and queue verification"]
    verify["Verify the paid charge and payer with Mollie"]
    lock["Lock the member and payment, then check eligibility"]
    commit["Commit payment confirmation, access and pending subscription"]
    schedule["Ask Mollie to schedule future charges"]
    linked{"Setup completed after checking the schedule?"}
    complete["Setup complete"]
    recover["Keep paid access and check setup recovery"]

    receive --> verify --> lock --> commit --> schedule --> linked
    linked -->|Yes| complete
    linked -->|No| failed["Schedule rejected or unsafe"] --> recover
    linked -->|Response lost| recover

    classDef receipt fill:transparent,stroke:#3b82f6,stroke-width:3px
    classDef billing fill:transparent,stroke:#8b5cf6,stroke-width:3px
    classDef success fill:transparent,stroke:#16a34a,stroke-width:3px
    classDef attention fill:transparent,stroke:#d97706,stroke-width:3px
    style failed fill:transparent,stroke:#ef4444,stroke-width:3px
    class receive receipt
    class verify,lock,schedule,linked billing
    class commit,complete success
    class recover attention
```

```mermaid
sequenceDiagram
    accTitle: First subscription payment verified by a queue worker
    accDescr: The worker verifies payment and commits access with a pending subscription before requesting future charges.
    participant M as Mollie
    participant H as MollieWebhookController
    participant Q as Laravel queue
    participant L as ReconcileMolliePayment
    participant S as MollieCheckoutService
    participant R as CheckoutLifecycle
    participant A as MemberAccessService
    participant B as MollieSubscriptionService

    rect rgba(59, 130, 246, 0.15)
        M->>+H: POST /billing/mollie/webhook with id=tr_7UhSN1zuXS
        H->>H: Save delivery with validated payment ID
        H--)Q: Dispatch event and queue listener with delivery UUID
        H-->>-M: 200 OK
    end
    Note over Q,L: A worker picks up the queued listener
    rect rgba(139, 92, 246, 0.15)
        Q->>+L: handle(event)
        L->>L: Load payment ID from delivery
        L->>+S: sync(paymentId)
        S->>S: assertConfigured()
        S->>M: GetPaymentRequest
        M-->>S: Payment details
        S->>S: Begin DB::transaction()
        S->>+R: lockMember(personId)
        R-->>-S: Person
        S->>S: Lock payment reference
        S->>S: matchesPurchase() and payer check
        S->>+R: hasSubscription(person)
        R-->>-S: false
    end
    rect rgba(22, 163, 74, 0.15)
        S->>A: periodStart() and periodEnd()
        S->>S: Save pending subscription and first billing date
        S->>+A: grant(purchase, payment, starts, ends)
        A->>A: createGrant()
        A-->>-S: Grant saved
        S->>S: Confirm payment, mark purchase paid and commit
    end
    rect rgba(139, 92, 246, 0.15)
        S->>+B: ensureCreated()
        B->>B: Claim setup and record attempt
        B->>M: POST /customers/{customerId}/subscriptions with interval and startDate
    end
    alt Accepted schedule with matching dates or a safe delay
        rect rgba(22, 163, 74, 0.15)
            M-->>B: Subscription ID, status and optional nextPaymentDate
            B->>B: Check startDate and any nextPaymentDate under the claim
            opt Safe delay before the original expiry
                B->>B: Lock and extend the unchanged first grant
            end
            B->>B: Commit the link and any expiry change together
        end
    else Request rejected or schedule unsafe
        rect rgba(239, 68, 68, 0.15)
            M-->>B: Rejection or conflicting schedule
            B->>B: Record failure or require review, preserve paid access
        end
    else No reliable response
        rect rgba(217, 119, 6, 0.15)
            B->>B: Record uncertainty and check existing schedules on retry
        end
    end
    B-->>-S: Return setup outcome
    S-->>-L: Return verification outcome
    L-->>-Q: Finish or request a retry
```

## What counts as paid?

Laravel checks the returned payment ID, the amount and currency against the saved purchase, and
the payer’s Mollie customer for a first subscription payment. The charge must be `paid` with a
payment timestamp. An open, failed, expired or canceled payment grants no access.

Laravel sets `confirmed_at` on the [payment reference (PaymentReference.php)][payment-model] and
marks the purchase paid when it creates the grant. For an example, see
[when a payment grants training access][payment-verification].

## Transactions and locking

`sync()` fetches the payment from Mollie before opening the database transaction. For fixed-duration
and first subscription payments, it locks the recipient before the payment reference, then checks
that the purchase still belongs to that recipient. [MemberAccessService.php][member-access-service]
calculates the period while the lock is held. Stamp cards skip the member lock.

Confirmation, the access grant and the pending subscription commit together. The subsequent Mollie request
runs outside that transaction. A failed link write leaves the paid period and the recovery record intact.

| Concurrent work | Protection |
| --- | --- |
| Two fixed-duration payments for one member | The second worker waits for the member lock before reading the latest expiry. Two 30-day purchases grant 60 days. |
| Two first subscription payments for one member | The member lock makes the pending subscription visible to the second confirmation. The extra charge needs review. |
| Two stamp cards | Each purchase has its own expiry and visit balance. |
| Two notifications for one charge | The payment lock and unique grant per payment prevent a second grant. |
| Two workers setting up renewals | A short claim on the subscription row selects one worker. The purchase key protects a repeated creation request for a limited time. |

## Idempotency and duplicate payments

- **Repeated checkout request:** Laravel reuses the [customer and payment keys][checkout-keys]
  when retrying creation after a lost response.
- **Repeated subscription request:** [MollieSubscriptionService.php][subscription-service] reuses
  `gym-subscription-{purchase ID}` within the [safe replay window][setup-recovery].
- **Same payment ID:** when `confirmed_at` is set, `sync()` skips the grant. A verified recurring
  first payment can still resume unfinished setup on a webhook replay.
- **Different first payment IDs:** a second successful charge for a closed purchase or a member with an active
  or pending subscription is flagged `requires_review`. See [duplicate charges][duplicate-charges].

## Failure handling and retries

### Who retries what?

| Situation | What happens next |
| --- | --- |
| Mollie does not receive `200 OK` | [Mollie makes up to ten delivery attempts][1] over 26 hours, including the first call. Each call times out after 15 seconds. Another accepted request can queue another job for the same payment ID. |
| Laravel returned `200 OK`, but the worker is stopped | The job waits in the asynchronous queue. Mollie has already received its acknowledgement. |
| Mollie returns `404` for `GET /payments/{id}` | The worker finishes without granting access or scheduling a retry. |
| Mollie returns a payment with a `subscriptionId` | The worker records `ignored` with reason `renewal` and grants no access. |
| Mollie finds a payment without a subscription ID, but checkout has no matching purchase yet | On the first attempt, the worker releases the job for **15 seconds** so checkout can commit. It fetches the payment again. If the purchase is still missing, it logs a warning and stops without granting access. |
| A timeout, rate limit, server error or other exception reaches the worker | The worker can try the same job up to **four times total**, waiting **15 seconds, 60 seconds, then 300 seconds** after successive failures. Each attempt reads the saved delivery before fetching the payment. |
| Subscription setup needs another attempt | `sync()` returns `retrying` with reason `setup_pending` and the listener throws to trigger the same queue retry policy. |
| The amount, currency or payer does not match | Verification ends without a new grant. A normal return completes the job and schedules no retry. |

Compare the HTTP response and worker outcome in the [webhook request log][webhook-log].
The listener timeout is **75 seconds**. The database queue’s default `retry_after` is **90 seconds**.
That setting controls when an abandoned job becomes available again. Keep it longer than the worker
timeout so another worker cannot pick up the same job while the first is still running.

For example, if the controller replies `200 OK` at 10:00 and the worker then loses its connection
to Mollie, Laravel retries the API lookup. The payer does not need to start another checkout.

### How to investigate a delayed confirmation

1. Find the `tr_…` ID in Mollie. [Trace the payment to its grant][payment-verification] and compare
   the HTTP response with the worker outcome in the [webhook request log][webhook-log].
2. Check that a worker is consuming the configured connection and queue. In local Docker development,
   `docker compose exec web php artisan queue:work` starts a foreground worker.
3. Use `docker compose exec -T web php artisan queue:failed` to find failed jobs. Check that the
   delivery still exists and fix the cause before running
   `docker compose exec -T web php artisan queue:retry <failed-job-id>`. Use the failed job’s ID.
   A retry fetches the payment again and can finish a billing operation.

### When can the payer try checkout again?

Before resuming or canceling a recurring checkout, Laravel checks every saved payment reference.
If any reference is confirmed, linked to a subscription, marked `requires_review` or belongs to
another provider or resource type, Laravel stops before contacting Mollie. The checkout stays
reserved for staff review.

To resume a recurring checkout, Laravel checks each unresolved payment with Mollie before
reusing a link. For a one-time purchase, it checks the latest unresolved attempt.

| Result | One-time purchase | First subscription payment |
| --- | --- | --- |
| Open | Reuse the saved HTTPS link if available. | Reuse the saved HTTPS link if available. |
| Pending or authorized | Wait for confirmation. | Keep the checkout reserved. |
| Paid | Verify and grant access once, then redirect to the return route. | Block reuse. The webhook or browser return can confirm the payment. |
| Failed, expired or canceled | Start a new attempt on the same purchase once no unresolved attempt remains. | Close the purchase when all attempts are terminal. Start a new checkout. |
| Lookup fails or details disagree | Keep the attempt reserved. | Keep the checkout reserved. |

If customer or payment creation fails, the buyer can retry the same checkout later. The error
message omits provider details. See [payment verification][payment-verification] for staff checks.

### Checking the first scheduled charge

[Purchase.php][purchase-model] exposes the saved `billing_interval` through `$purchase->interval`.
[BillingInterval.php][billing-interval] calculates the first expiry with `endFrom()` and formats the
interval with `forMollie()`. A purchase saved as `1 year` sends `12 months`. Recovery normalizes the
interval from Mollie before comparing it with the purchase. Editing the plan leaves the purchase unchanged.

[MollieSubscriptionService.php][subscription-service] sends `creation_start_date` as `startDate`.
Both creation and recovery pass the schedule to `link()`, which requires an ID and `active` or `pending`
status. A conflicting `startDate` on a newly created schedule triggers `requires_review` even
when Mollie omits `nextPaymentDate`. Laravel keeps the ID and the original grant. During recovery,
the worker checks `startDate` before linking a match.

Once those checks pass, a supplied `nextPaymentDate` makes the worker lock the subscription
under its original claim and run `reconcileFirstPeriod()`.

| `nextPaymentDate` | Result |
| --- | --- |
| Missing or equal to the requested date | Complete setup and keep the original expiry. A missing date stays `NULL`. |
| Later, within the [first-period limits][first-charge] | Lock the grant for the purchase and confirmed payment. Extend it only if its expiry still equals the original local midnight. Store the new midnight in UTC. |
| Invalid, earlier, outside the limits, or unsafe to apply | Keep access unchanged. Save the subscription ID and status, flag `requires_review` with `subscription_mismatch`, and leave `provider_next_payment_date` unchanged. |

On completion, Laravel stores `provider_next_payment_date` as a calendar date. The original
`creation_start_date` stays fixed for retries. A failed link write rolls back any extension
in the same transaction. The first grant was committed earlier and remains available.

### Recovering subscription creation

The paid grant and pending subscription commit together before Laravel contacts Mollie. A timeout
can leave a live schedule at Mollie, so repeating creation blindly risks charging the payer twice.

Only pending subscriptions with `billing_owner` set to `laravel` qualify.
The row must have no provider subscription ID, a setup state of `pending`, `creating` or
`reconciling`, and no future `next_retry_at`.

```mermaid
flowchart TD
    accTitle: Recover the first subscription schedule
    accDescr: Creation and recovery share a date check. An unsafe date keeps paid access and the schedule ID for review.
    A["Paid access saved"] --> B["Request schedule"]
    B -->|Active or pending with ID| G{"First charge date check"}
    G -->|Missing or unchanged| C["Complete setup and keep history"]
    G -->|Safe delay| H["Extend the original grant"] --> C
    G -->|Unsafe| I["Keep the grant and schedule ID for review"]
    B -->|Invalid ID or status| E["Stop for review"]
    B -->|Uncertain| D["Check Mollie on retry"]
    D -->|One verified match| G
    D -->|No match, safe replay| B
    D -->|Ambiguous or unsafe| E
    B -->|First request rejected| F["Stop: creation failed"]
    classDef paid fill:transparent,stroke:#16a34a,stroke-width:3px
    classDef work fill:transparent,stroke:#8b5cf6,stroke-width:3px
    classDef review fill:transparent,stroke:#d97706,stroke-width:3px
    class A,C,H paid
    class B,G work
    class D,E,I review
    style F fill:transparent,stroke:#ef4444,stroke-width:3px
```

The worker saves the outcome and [error history][setup-errors] in one update guarded by `last_attempt_at`.
After another worker claims the row, the previous worker cannot overwrite its result. A successful
retry preserves earlier failures and can extend the original grant without creating a second one.

For example, Mollie creates `sub_123` but the database becomes unavailable before Laravel saves the ID.
The original attempt remains on the [subscription record (BillingSubscription.php)][subscription-model].
After the worker's 90-second claim expires, another verification of the same paid charge can resume setup.
It reads the payer's subscriptions across pages, looking for `metadata.purchase_id` from the saved purchase.

| Result | Next step |
| --- | --- |
| One match | Verify customer, amount, currency, normalized interval, original start date, ID and active or pending status. Apply the [first charge date check][first-date-check] before completing setup. |
| Multiple matches or inconsistent details | Stop at `requires_review`. Check the payer and schedules in Mollie before taking action. |
| No match | Reuse the purchase key only within 50 minutes of the first recorded request, leaving a margin before [Mollie's one-hour limit][2]. Later, stop for review. Never move a past billing date forward. |
| Timeout, temporary provider error or failed lookup | Save a short reason code. Allow another claim after 15 seconds and let the queued listener retry with its configured delays. |
| First creation rejected with HTTP 400 or 422 | Record `failed` and stop automatic creation. Check the billing details before correcting the cause. |

> [!WARNING]
>
> `next_retry_at` records eligibility. It does not enqueue work. After queue exhaustion, an operator must
> investigate the failed job and retry it once the cause is fixed. Keep live recurring billing disabled until scheduled recovery, staff procedures and renewal processing are available.

[webhook-middleware]: ../../app/Http/Middleware/LogMollieWebhook.php
[middleware-priority]: ../../bootstrap/app.php
[webhook-model]: ../../app/Models/Billing/WebhookRequest.php
[webhook-service]: ../../app/Services/Billing/WebhookLog.php
[mollie-webhook-controller]: ../../app/Http/Controllers/Billing/MollieWebhookController.php
[payment-listener]: ../../app/Listeners/Billing/ReconcileMolliePayment.php
[retries]: #who-retries-what
[webhook-log]: mollie.md#webhook-request-log
[webhook-request]: ../../app/Http/Requests/Billing/MollieWebhookRequest.php
[webhook-body]: mollie.md#what-does-the-webhook-contain
[webhook-event]: ../../app/Events/Billing/MolliePaymentWebhookReceived.php
[mollie-checkout-service]: ../../app/Services/Billing/MollieCheckoutService.php
[queue-config]: ../../config/queue.php
[1]: https://docs.mollie.com/reference/webhooks#retry-schema
[payment-model]: ../../app/Models/Billing/PaymentReference.php
[member-access-service]: ../../app/Services/Members/MemberAccessService.php
[subscription-service]: ../../app/Services/Billing/MollieSubscriptionService.php
[billing-interval]: ../../app/Services/Memberships/BillingInterval.php
[first-charge]: ../features/subscriptions.md#confirm-the-first-scheduled-charge
[first-date-check]: #checking-the-first-scheduled-charge
[subscription-model]: ../../app/Models/Billing/BillingSubscription.php
[payment-verification]: ../features/payment-verification.md
[duplicate-charges]: ../features/subscriptions.md#when-two-first-payments-succeed
[setup-recovery]: #recovering-subscription-creation
[2]: https://docs.mollie.com/reference/api-idempotency
[setup-errors]: ../logic/data-model/billing.md#subscription-error-history
[purchase-model]: ../../app/Models/Memberships/Purchase.php
[payment-controller]: ../../app/Http/Controllers/Billing/PaymentController.php
[payment-routes]: ../../routes/web.php
[payment-page]: ../../resources/js/pages/billing/Payment.vue
[checkout-lifecycle]: ../../app/Services/Billing/CheckoutLifecycle.php
[hosted-tests]: ../../tests/Feature/Http/Controllers/Billing/PaymentController/HostedPaymentTest.php
[recurring-tests]: ../../tests/Feature/Http/Controllers/Memberships/CheckoutController/RecurringCheckoutTest.php
[checkout-keys]: mollie.md#how-does-laravel-retry-checkout-creation
