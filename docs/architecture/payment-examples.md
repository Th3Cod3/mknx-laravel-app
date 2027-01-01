# Worked examples: paying for a membership

## Where to start

- **New to checkout?** [Follow a €40 purchase from the payment screen to training access][first].
- **Laravel still shows an open payment?** Compare [an expired attempt][expired] with
  [a charge the buyer already paid][paid]. Only one needs a replacement.
- **The connection dropped before checkout opened?** [Trace a retry without a saved payment ID][lost].
- **Two requests reported the same charge?** [Compare the browser and webhook paths][order].
- **A buyer wants to change plans?** Compare [canceling an open checkout][cancel] with
  [a payment record that requires staff review][review].

Each example starts with an existing purchase and a verified buyer. The tables show Laravel’s
records for that purchase. IDs are illustrative. A note in a sequence diagram summarizes
steps covered in the linked example. For all routes and status rules, see the
[payment workflow][workflow]. For the buyer’s next step, see [payment verification][buyer-guide].

## Successful one-time checkout

Alex opens a €40 fixed-duration membership purchase. Staff have since raised the plan price
to €50. The payment screen and the request to Mollie both use the €40 agreed at checkout.
In this example the browser returns before the webhook worker runs.

```mermaid
flowchart TD
    accTitle: Pay the saved price for a fixed membership
    accDescr: The buyer pays 40 euros. Laravel verifies the charge before granting training access.
    open["Review the €40 purchase"] --> create["Create a €40 payment and save its ID"]
    create --> pay["Pay at Mollie and return"]
    pay --> verify["Verify the paid charge against the purchase"]
    verify --> grant["Confirm payment and grant access"]
    classDef action fill:transparent,stroke:#3b82f6,stroke-width:3px
    classDef work fill:transparent,stroke:#8b5cf6,stroke-width:3px
    class open,pay action
    class create,verify work
    style grant fill:transparent,stroke:#16a34a,stroke-width:3px
```

```mermaid
sequenceDiagram
    accTitle: Create and confirm a one-time payment
    accDescr: The controller shows the saved purchase. The service stores an open reference and confirms it only after a provider lookup.
    actor Buyer
    participant Pay as PaymentController
    participant Service as MollieCheckoutService
    participant DB as Database
    participant Mollie
    rect rgba(59, 130, 246, 0.15)
        Buyer->>Pay: GET /checkout/{checkout}/purchases/{purchase}/pay
        Pay-->>Buyer: Show recipient and €40
        Buyer->>Pay: POST /checkout/{checkout}/purchases/{purchase}/pay
    end
    rect rgba(139, 92, 246, 0.15)
        Pay->>Service: start(purchase)
        Service->>DB: Lock member and pending purchase
        Service->>Mollie: POST /payments for EUR 40.00
        Mollie-->>Service: tr_first and hosted URL
        Service->>DB: Save open reference and commit
        Service-->>Pay: Hosted URL
    end
    rect rgba(59, 130, 246, 0.15)
        Pay-->>Buyer: Redirect to Mollie
        Buyer->>Mollie: Pay €40
        Buyer->>Pay: GET /checkout/{checkout}/purchases/{purchase}/return
    end
    rect rgba(139, 92, 246, 0.15)
        Pay->>Service: sync(tr_first)
        Service->>Mollie: GET /payments/tr_first
        Mollie-->>Service: Matching paid charge with payment time
    end
    rect rgba(22, 163, 74, 0.15)
        Service->>DB: Confirm charge, mark purchase paid and grant access
        Pay-->>Buyer: Show confirmation
    end
```

| Record | Before | Hosted link created | After verification |
| --- | --- | --- | --- |
| Purchase | Pending, €40 | Pending, €40 | Paid, €40 |
| `tr_first` | No reference | Open | Paid, `confirmed_at` set |
| Access grants | 0 | 0 | 1 |

**Review:** [PaymentController::pay() and begin()][controller] → [startPayment() and sync()][service].
In [HostedPaymentTest.php][hosted-tests], compare `shows the saved price and billing interval without exposing checkout credentials`
with `reuses the hosted link and verifies a one-time payment once across return and webhook`.

## Expired payment after a missed webhook

Alex left a stamp card checkout without paying. Laravel still shows `tr_old` as open.
On retry, Mollie reports that it expired. Laravel keeps the purchase and replaces the payment.
Once the new link opens, [payment and confirmation follow the usual steps][first].

```mermaid
flowchart TD
    accTitle: Replace an expired stamp card payment
    accDescr: Expiry is saved separately so a failed replacement cannot reopen the old link.
    retry["Retry the same purchase"] --> old["Verify and save the expiry"]
    old --> create{"Did Laravel receive a new link?"}
    create -->|Yes| pay["Pay through the new link"]
    pay --> verify["Verify the new charge on return"]
    verify --> done["Grant access once"]
    create -->|Request fails| fail["No new reference saved"]
    fail --> wait["Retry later with the old attempt still closed"]
    classDef action fill:transparent,stroke:#3b82f6,stroke-width:3px
    classDef work fill:transparent,stroke:#8b5cf6,stroke-width:3px
    class retry,pay action
    class old,create,verify work
    style done fill:transparent,stroke:#16a34a,stroke-width:3px
    style fail fill:transparent,stroke:#ef4444,stroke-width:3px
    style wait fill:transparent,stroke:#d97706,stroke-width:3px
```

```mermaid
sequenceDiagram
    accTitle: Commit the expiry before creating a replacement
    accDescr: The old payment stays expired on both paths. Only a verified replacement grants access.
    actor Buyer
    participant Pay as PaymentController
    participant Service as MollieCheckoutService
    participant DB as Database
    participant Mollie
    rect rgba(59, 130, 246, 0.15)
        Buyer->>Pay: POST /checkout/{checkout}/purchases/{purchase}/pay
        Pay->>Service: start(purchase)
    end
    rect rgba(139, 92, 246, 0.15)
        Service->>Mollie: GET /payments/tr_old
        Mollie-->>Service: Expired, matching ID and amount
        Service->>DB: Commit expired status
        Service->>DB: Lock member and purchase, recheck attempts
        Service->>Mollie: POST /payments with attempt key ending in -1
    end
    alt Replacement created and paid
        rect rgba(139, 92, 246, 0.15)
            Mollie-->>Service: tr_new and hosted URL
            Service->>DB: Save reference and commit
            Note over Buyer,Mollie: Usual checkout — pay, return and verify tr_new
        end
        rect rgba(22, 163, 74, 0.15)
            Service->>DB: Confirm and grant access once
        end
    else Creation request fails
        rect rgba(239, 68, 68, 0.15)
            Mollie-->>Service: Provider error
            Service->>DB: Roll back replacement transaction
        end
        rect rgba(217, 119, 6, 0.15)
            Note over Pay,DB: Retry later — tr_old remains expired
        end
    end
```

| Record | Before retry | Creation fails | Replacement paid and verified |
| --- | --- | --- | --- |
| Purchase | Pending | Pending | Paid |
| `tr_old` | Open | Expired | Expired |
| `tr_new` | No reference | No reference | Paid |
| Access grants | 0 | 0 | 1 |

**Review:** [verifyOneTimeAttempt() and startCheckout()][service] keep the transactions separate.
In [HostedPaymentTest.php][hosted-tests], `replaces a closed one-time link after a missed webhook`
checks the replacement **before** payment: two references and zero grants. The [confirmation
example][order] covers what happens next.

## Paid purchase after a missed webhook

Sam paid for a fixed membership and closed the browser. The notification never arrived.
The same retry button as in the [expired example][expired] now recovers the original charge.

```mermaid
flowchart TD
    accTitle: Recover a paid charge without taking another payment
    accDescr: A matching paid charge grants access. A failed lookup leaves the attempt reserved.
    retry["Retry the pending purchase"] --> check{"Look up the saved payment"}
    check -->|Matching paid charge| grant["Confirm and grant access once"]
    grant --> done["Return without another lookup"]
    check -->|Mollie unavailable| fail["Verification failed"]
    fail --> wait["Keep the attempt for later verification"]
    style retry fill:transparent,stroke:#3b82f6,stroke-width:3px
    style check fill:transparent,stroke:#8b5cf6,stroke-width:3px
    classDef success fill:transparent,stroke:#16a34a,stroke-width:3px
    class grant,done success
    style fail fill:transparent,stroke:#ef4444,stroke-width:3px
    style wait fill:transparent,stroke:#d97706,stroke-width:3px
```

```mermaid
sequenceDiagram
    accTitle: Verify the existing payment on retry
    accDescr: A successful lookup sends the buyer to confirmation. Neither outcome creates a new payment.
    actor Buyer
    participant Pay as PaymentController
    participant Service as MollieCheckoutService
    participant DB as Database
    participant Mollie
    rect rgba(59, 130, 246, 0.15)
        Buyer->>Pay: POST /checkout/{checkout}/purchases/{purchase}/pay
        Pay->>Service: start(purchase)
    end
    rect rgba(139, 92, 246, 0.15)
        Service->>DB: Find unresolved tr_paid
        Service->>Mollie: GET /payments/tr_paid
    end
    alt Payment matches
        rect rgba(22, 163, 74, 0.15)
            Mollie-->>Service: Paid with matching details
            Service->>DB: Confirm payment and grant access
            Service->>DB: Recheck paid purchase under lock
            Service-->>Pay: Local return URL
            Pay-->>Buyer: Redirect to return route
            Buyer->>Pay: GET /checkout/{checkout}/purchases/{purchase}/return
            Pay-->>Buyer: Confirm without another lookup
        end
    else Provider unavailable
        rect rgba(239, 68, 68, 0.15)
            Mollie-->>Service: Lookup fails
            Service-->>Pay: Payment validation error
        end
        rect rgba(217, 119, 6, 0.15)
            Pay-->>Buyer: Try again later
            Note over DB: A later webhook can still confirm tr_paid
        end
    end
```

| Record | Before | Lookup fails | Paid charge verified |
| --- | --- | --- | --- |
| Purchase | Pending | Pending | Paid |
| Only reference, `tr_paid` | Open | Open | Paid |
| Access grants | 0 | 0 | 1 |

**Review:** [verifyOneTimeAttempt() → sync()][service] and [complete()][controller].
In [HostedPaymentTest.php][hosted-tests], see `confirms a missed one-time payment on retry and returns without another lookup`
and `keeps an unverifiable link reserved and lets the webhook confirm the payment later`.

## Lost payment creation response

The connection drops after Laravel sends `POST /payments` for a new one-time purchase.
Laravel has no payment ID to look up. Mollie may already have created a payment.
The buyer retries the same purchase while the original request key is still valid. Both
attempts enter through [the same payment controller][first].

```mermaid
flowchart TD
    accTitle: Retry creation with the same request key
    accDescr: With no saved reference the attempt count stays at zero. Laravel repeats the same key and saves the returned payment once.
    start["Start checkout"] --> send["Send payment key ending in -0"]
    send --> lost["Response lost"]
    lost --> pending["Keep purchase pending with zero references"]
    pending --> retry["Buyer retries"]
    retry --> replay["Send the same payment key"]
    replay --> saved["Save one open reference and its link"]
    classDef action fill:transparent,stroke:#3b82f6,stroke-width:3px
    classDef work fill:transparent,stroke:#8b5cf6,stroke-width:3px
    class start,retry action
    class send,replay work
    style lost fill:transparent,stroke:#ef4444,stroke-width:3px
    style pending fill:transparent,stroke:#d97706,stroke-width:3px
    style saved fill:transparent,stroke:#16a34a,stroke-width:3px
```

```mermaid
sequenceDiagram
    accTitle: Repeat a payment request after a lost response
    accDescr: Both requests use the same purchase and attempt count. A successful response gives Laravel a payment ID for later verification.
    actor Buyer
    participant Service as Laravel checkout
    participant DB as Database
    participant Mollie
    rect rgba(59, 130, 246, 0.15)
        Buyer->>Service: Start payment
    end
    rect rgba(139, 92, 246, 0.15)
        Service->>Mollie: POST /payments with gym-payment-{purchaseId}-0
    end
    rect rgba(239, 68, 68, 0.15)
        Mollie--xService: Response lost
        Service->>DB: Roll back creation transaction
    end
    rect rgba(217, 119, 6, 0.15)
        Service-->>Buyer: Try again later
    end
    rect rgba(59, 130, 246, 0.15)
        Buyer->>Service: Retry the same purchase
    end
    rect rgba(139, 92, 246, 0.15)
        Service->>DB: Recheck purchase and count references
        DB-->>Service: Pending, zero references
        Service->>Mollie: POST /payments with gym-payment-{purchaseId}-0
    end
    rect rgba(22, 163, 74, 0.15)
        Mollie-->>Service: Payment ID and hosted URL
        Service->>DB: Save one open reference
        Service-->>Buyer: Redirect to hosted checkout
    end
```

| Record | Before | After lost response | After successful retry |
| --- | --- | --- | --- |
| Purchase | Pending | Pending | Pending |
| Saved payment references | 0 | 0 | 1 open |
| Access grants | 0 | 0 | 0 |

**Review:** [startPayment()][service] constructs the [idempotency key][keys]. In [HostedPaymentTest.php][hosted-tests],
`retries creation with the same key without exposing provider errors` simulates a `502` and checks
both keys. Only Mollie can confirm whether the first request created a remote payment.

## Browser return or webhook first

Mollie marks `tr_once` paid. The buyer returns to Laravel and Mollie sends a webhook.
What matters is which path **finishes verification first**. A `200 OK` from the webhook
endpoint only acknowledges delivery. The queued job may still be waiting.
For the steps before the worker runs, see [webhook delivery and dispatch][delivery].
Both paths use the [same payment checks][checks].

```mermaid
flowchart TD
    accTitle: Confirm the same charge through two paths
    accDescr: The first verification creates one grant. The other path either skips the lookup or recognizes a duplicate.
    charge["Buyer pays at Mollie"] --> first{"Which path confirms first?"}
    first -->|Browser| browser["Return verifies and grants access"]
    browser --> worker["Worker fetches the same charge and sees confirmation"]
    first -->|Worker| webhook["Worker verifies and grants access"]
    webhook --> skip["Return sees paid purchase and skips lookup"]
    worker --> one["One grant for tr_once"]
    skip --> one
    style charge fill:transparent,stroke:#3b82f6,stroke-width:3px
    classDef work fill:transparent,stroke:#8b5cf6,stroke-width:3px
    classDef success fill:transparent,stroke:#16a34a,stroke-width:3px
    class first,worker,skip work
    class browser,webhook,one success
```

```mermaid
sequenceDiagram
    accTitle: Compare browser-first and worker-first confirmation
    accDescr: Both paths can call sync. The browser skips it for a paid purchase and a later worker detects the confirmed reference.
    participant Return as Browser return
    participant Worker as Webhook worker
    participant Service as MollieCheckoutService
    participant DB as Database
    alt Browser confirms first
        rect rgba(59, 130, 246, 0.15)
            Return->>Service: complete calls sync(tr_once)
        end
        rect rgba(139, 92, 246, 0.15)
            Note over Service: Fetch and verify tr_once with Mollie
        end
        rect rgba(22, 163, 74, 0.15)
            Service->>DB: Confirm and grant access
        end
        rect rgba(139, 92, 246, 0.15)
            Worker->>Service: sync(tr_once)
            Note over Service: Repeat the provider checks
            Service->>DB: Lock reference and read confirmed_at
        end
        rect rgba(22, 163, 74, 0.15)
            Service-->>Worker: Duplicate, grant unchanged
        end
    else Worker confirms first
        rect rgba(59, 130, 246, 0.15)
            Worker->>Service: sync(tr_once)
        end
        rect rgba(139, 92, 246, 0.15)
            Note over Service: Fetch and verify tr_once with Mollie
        end
        rect rgba(22, 163, 74, 0.15)
            Service->>DB: Confirm and grant access
        end
        rect rgba(139, 92, 246, 0.15)
            Return->>DB: Load purchase for complete
        end
        rect rgba(22, 163, 74, 0.15)
            DB-->>Return: Paid, skip provider lookup
        end
    end
```

| Record | Before verification | Browser first | Worker first |
| --- | --- | --- | --- |
| Purchase | Pending | Paid | Paid |
| `tr_once` | Open | Confirmed | Confirmed |
| Access grants | 0 | 1 | 1 |

**Review:** [complete()][controller] and [ReconcileMolliePayment::handle()][worker] both use
[sync()][service]. If the calls overlap, [the payment lock][locks] protects the grant.
In [HostedPaymentTest.php][hosted-tests], `reuses the hosted link and verifies a one-time payment once across return and webhook`
covers the browser-first path. `confirms a missed one-time payment on retry and returns without another lookup`
checks the already-paid return path. These tests run sequentially.

## Cancel an open recurring checkout

Alex wants a different plan. The first recurring payment is open, the purchase is pending
and no subscription exists. Alex selects **Cancel unpaid checkout**, then **Confirm cancellation**.
Laravel must check whether the hosted link can still take payment.
The diagram starts after [the local reference checks][review] pass.

```mermaid
flowchart TD
    accTitle: Cancel an open first payment only when safe
    accDescr: An open cancelable payment can be canceled remotely. An uncertain result leaves the purchase pending.
    request["Buyer confirms cancellation"] --> verify["Verify the payment with Mollie"]
    verify --> allowed{"Open and cancelable?"}
    allowed -->|No, still processing| wait["Keep checkout reserved"]
    allowed -->|Yes| cancel["Ask Mollie to cancel"]
    cancel --> result{"Verified response?"}
    result -->|Canceled| closed["Cancel purchase and return to plans"]
    result -->|Still open| wait
    result -->|Lookup failed| error["Report verification failure"]
    error --> wait
    style request fill:transparent,stroke:#3b82f6,stroke-width:3px
    classDef work fill:transparent,stroke:#8b5cf6,stroke-width:3px
    class verify,allowed,cancel,result work
    style closed fill:transparent,stroke:#16a34a,stroke-width:3px
    style error fill:transparent,stroke:#ef4444,stroke-width:3px
    style wait fill:transparent,stroke:#d97706,stroke-width:3px
```

```mermaid
sequenceDiagram
    accTitle: Check the result of canceling a first payment
    accDescr: Laravel checks the charge before and after the cancel request. It releases the checkout only after a verified terminal result.
    actor Buyer
    participant Pay as PaymentController
    participant Checkout as CheckoutLifecycle
    participant DB as Database
    participant Mollie
    rect rgba(59, 130, 246, 0.15)
        Buyer->>Pay: DELETE /checkout/{checkout}/purchases/{purchase}/pay
        Pay->>Checkout: cancel(purchase)
    end
    rect rgba(139, 92, 246, 0.15)
        Note over Checkout,DB: Member locked, purchase and references eligible
        Checkout->>Mollie: GET /payments/tr_first
        Mollie-->>Checkout: Matching open and cancelable payment
        Checkout->>Mollie: DELETE /payments/tr_first
    end
    alt Mollie confirms cancellation
        rect rgba(139, 92, 246, 0.15)
            Mollie-->>Checkout: Canceled payment
            Checkout->>Checkout: Recheck ID, amount, currency and customer
        end
        rect rgba(22, 163, 74, 0.15)
            Checkout->>DB: Mark reference and purchase canceled
            Pay-->>Buyer: Redirect to /membership
        end
    else Mollie still reports open
        rect rgba(217, 119, 6, 0.15)
            Mollie-->>Checkout: Payment still open
            Pay-->>Buyer: Cannot cancel yet
        end
    else Provider request fails
        rect rgba(239, 68, 68, 0.15)
            Mollie-->>Checkout: Provider error
            Checkout-->>Pay: Verification failed
        end
        rect rgba(217, 119, 6, 0.15)
            Pay-->>Buyer: Try again later
        end
    end
```

| Record | Before | Cancellation confirmed | Result uncertain |
| --- | --- | --- | --- |
| Purchase | Pending | Canceled | Pending |
| `tr_first` | Open | Canceled | Open locally |
| Subscriptions and grants | None | None | None |

**Review:** [cancel(), closeUnpaid() and verifyAttempt()][lifecycle] enforce the
[cancellation rules][cancel-rules]. See `starts a first payment for the payer and cancels only after Mollie confirms`
in [HostedPaymentTest.php][hosted-tests] and `keeps the checkout reserved when Mollie cannot confirm cancellation`
in [RecurringCheckoutTest.php][recurring-tests].

## Ineligible payment reference

Sam tries to resume a recurring checkout. One saved reference looks open and has a hosted URL,
but another names a different provider. Returning the first link would skip the conflicting record.
Laravel checks **all** local references before it asks Mollie about any of them.

```mermaid
flowchart TD
    accTitle: Block an unsafe recurring payment link
    accDescr: One ineligible reference stops the entire checkout before a provider request or redirect.
    retry["Buyer tries to resume"] --> read["Load both payment references"]
    read --> check["Second reference belongs to another provider"]
    check --> block["Reject link reuse before contacting Mollie"]
    block --> wait["Keep purchase pending for staff review"]
    style retry fill:transparent,stroke:#3b82f6,stroke-width:3px
    classDef work fill:transparent,stroke:#8b5cf6,stroke-width:3px
    class read,check work
    style block fill:transparent,stroke:#ef4444,stroke-width:3px
    style wait fill:transparent,stroke:#d97706,stroke-width:3px
```

```mermaid
sequenceDiagram
    accTitle: Reject a conflicting reference before any remote call
    accDescr: The second reference belongs to another provider. Validation stops checkout and leaves both records unchanged.
    actor Buyer
    participant Pay as PaymentController
    participant Service as MollieCheckoutService
    participant Checkout as CheckoutLifecycle
    participant DB as Database
    rect rgba(59, 130, 246, 0.15)
        Buyer->>Pay: POST /checkout/{checkout}/purchases/{purchase}/pay
        Pay->>Service: start(purchase)
    end
    rect rgba(139, 92, 246, 0.15)
        Service->>DB: Lock member and purchase, check eligibility
        Service->>Checkout: closeUnpaid(purchase, false)
        Checkout->>DB: Read all saved attempts
        DB-->>Checkout: Open Mollie payment and another provider
    end
    rect rgba(239, 68, 68, 0.15)
        Checkout-->>Service: Throw payment validation error
        Service->>DB: Roll back without changing either reference
    end
    rect rgba(217, 119, 6, 0.15)
        Pay-->>Buyer: This payment requires staff review.
    end
```

| Record | Before | After rejection |
| --- | --- | --- |
| Purchase | Pending | Pending |
| Saved references | 2 | Same 2, unchanged |
| Access grants | 0 | 0 |

The message asks the buyer to contact staff. This validation error does **not** write
`requires_review` to the purchase. An already confirmed reference, a subscription link,
a non-payment resource or a reference already marked `requires_review` also blocks the request.
The [retry rules][retry-rules] apply the same local checks before cancellation.

**Review:** [startCheckout()][service] → [closeUnpaid()][lifecycle].
In [RecurringCheckoutTest.php][recurring-tests], `blocks ineligible recurring payment links before contacting Mollie`
checks each reason. `checks every recurring reference before resuming an open payment` covers
the two-reference case and asserts zero Mollie requests.

[first]: #successful-one-time-checkout
[expired]: #expired-payment-after-a-missed-webhook
[paid]: #paid-purchase-after-a-missed-webhook
[lost]: #lost-payment-creation-response
[order]: #browser-return-or-webhook-first
[cancel]: #cancel-an-open-recurring-checkout
[review]: #ineligible-payment-reference
[workflow]: payment-workflow.md
[buyer-guide]: ../features/payment-verification.md
[keys]: mollie.md#how-does-laravel-retry-checkout-creation
[locks]: payment-workflow.md#transactions-and-locking
[delivery]: payment-workflow.md#webhook-request-tracking
[checks]: payment-workflow.md#what-counts-as-paid
[cancel-rules]: payment-workflow.md#cancel-an-unpaid-recurring-checkout
[retry-rules]: payment-workflow.md#when-can-the-payer-try-checkout-again
[controller]: ../../app/Http/Controllers/Billing/PaymentController.php
[service]: ../../app/Services/Billing/MollieCheckoutService.php
[lifecycle]: ../../app/Services/Billing/CheckoutLifecycle.php
[worker]: ../../app/Listeners/Billing/ReconcileMolliePayment.php
[hosted-tests]: ../../tests/Feature/Http/Controllers/Billing/PaymentController/HostedPaymentTest.php
[recurring-tests]: ../../tests/Feature/Http/Controllers/Memberships/CheckoutController/RecurringCheckoutTest.php
