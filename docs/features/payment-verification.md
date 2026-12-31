# When does a Mollie payment grant training access?

A member gets a training period once Laravel verifies a paid charge and records an access grant.

If a guardian paid for a child, look for the grant under the child’s name.

This guide covers one-time purchases and the first payment of a subscription. Later subscription charges
require separate renewal processing.

## What is a payment ID and where can I find it?

A payment ID identifies one payment attempt. Look for `tr_…` in the Mollie Dashboard or ask staff
to look it up using the date, amount and plan name. See [which Mollie ID to use][mollie-ids].

## What happens after Mollie sends a notification?

Mollie sends only the payment ID, for example `id=tr_7UhSN1zuXS`. The [webhook body][webhook-body]
looks the same whether the payment succeeded, failed or expired.

Laravel queues a job to fetch the latest payment from Mollie. The worker checks the amount and
currency against the **saved purchase**, even if the plan price has changed since then.
If Mollie shows a paid charge but access is missing, [check the worker and retries][job-checks]
before asking the payer to try again.

> [!IMPORTANT]
>
> A `200 OK` confirms that Laravel received the notification. Before assuming the member has access,
> check `confirmed_at` and the [training period linked to the payment][period].

```mermaid
flowchart TD
    accTitle: How Laravel verifies a purchase payment
    accDescr: A matching paid charge grants access once. A second first payment may need manual review.
    charge["Fetch the charge from Mollie"] --> match{"Known purchase payment with matching ID, amount and currency?"}
    match -->|No| stop["No new access"]
    match -->|Yes| done{"Already confirmed or flagged for review?"}
    done -->|Yes| stop
    done -->|No| paid{"Has Mollie confirmed payment?"}
    paid -->|No| stop
    paid -->|Yes| kind{"First subscription payment?"}
    kind -->|No| grant["Confirm payment and grant access to the member"]
    kind -->|Yes| payer{"Does the Mollie customer match the payer?"}
    payer -->|No| stop
    payer -->|Yes| eligible{"Purchase pending and no active or pending subscription for this member?"}
    eligible -->|No| review["Flag the charge for manual review without granting access"]
    eligible -->|Yes| closed{"Attempt already failed, expired or canceled?"}
    closed -->|Yes| stop
    closed -->|No| subscribe["Confirm payment, grant access and save the first billing date"]
    subscribe --> setup["Create or recover the schedule and check the first charge date"]

    classDef check fill:#ede9fe,stroke:#7c3aed,color:#2e1065
    classDef success fill:#dcfce7,stroke:#15803d,color:#052e16
    classDef stopped fill:#fef3c7,stroke:#b45309,color:#451a03
    classDef manual fill:#ffe4e6,stroke:#be123c,color:#4c0519
    class charge,match,done,paid,kind,payer,eligible,closed check
    class subscribe,grant,setup success
    class stop stopped
    class review manual
```

For the Laravel methods behind these checks, see the [payment verification call stack][verification-stack].

## When can the member train?

| Purchase | How Laravel sets the access period |
| --- | --- |
| Fixed duration | Start at confirmation or at the end of the member’s existing fixed access, whichever is later. Add the purchased number of days. |
| Stamp card | Give each card its own visit balance and expiry. Buying another card leaves the first card’s expiry unchanged. |
| First subscription payment | Grant one billing interval immediately. A [confirmed first charge date][first-charge] can extend that same period. |

See [training access][training-access] for the exact start, expiry, and visit rules.

## What does “flagged for review” mean?

`requires_review` means Laravel stopped automatic processing. Check which record carries the flag:

- **Payment:** A first subscription payment succeeded after the purchase closed or while the member
  already had an active or pending subscription. Laravel grants no extra access and issues no
  automatic refund. Staff should [compare the charges][two-charges] before deciding on a refund.
- **Subscription setup:** The member keeps the paid period. Laravel may have found several matches
  or linked a schedule whose first charge date needs review. Staff should [check the schedule][recovery]
  even if a subscription ID is present. Avoid creating a replacement or asking the payer to pay again.

## What if the payer sees two charges?

Compare the Mollie payment IDs first. Two notifications with the **same ID** refer to one payment.
Processing it again leaves the original grant unchanged. For **different IDs**, check which member
and purchase each charge covers. A guardian may have paid for two children.

| What happened for the same member? | What staff should check |
| --- | --- |
| **Another 30 days of fixed access.** The current period covers 8 November. The member buys another 30 days on 5 November. | **Compare access dates.** The new grant covers 9 November through 8 December, counting both dates in The Hague. |
| **Two first payments for one subscription.** Both payment IDs show as paid in Mollie. | **Review the second charge.** Match each payment to its purchase and check which payment funded the grant. Compare the subscription in Mollie before refunding an extra charge manually. |

For a confirmed payment, match the payment reference ID to `access_grants.payment_reference_id` and check the member and dates.
If Mollie shows a paid charge that Laravel hasn’t confirmed or flagged for review, [check the queue][job-checks],
the saved purchase and, for subscriptions, the payer’s Mollie customer.

## What if payment succeeded but renewals are missing?

Check the confirmed payment and access dates first. The member keeps the first paid period
while Laravel sets up renewals. Ask the payer to avoid a second checkout.

For staff investigating a missing subscription ID, check the [setup record][setup]. A `creating` or
`reconciling` attempt can resume on a queue retry. For `failed`, `requires_review` or an overdue attempt
with no worker running, follow the [recovery checks][recovery]. Confirm whether Mollie already has a
schedule for this purchase before taking any action.

[two-charges]: #what-if-the-payer-sees-two-charges
[first-charge]: subscriptions.md#confirm-the-first-scheduled-charge
[period]: #when-can-the-member-train
[setup]: subscriptions.md#what-to-check-when-access-is-missing
[webhook-body]: ../architecture/mollie.md#what-does-the-webhook-contain
[job-checks]: ../architecture/payment-workflow.md#how-to-investigate-a-delayed-confirmation
[recovery]: ../architecture/payment-workflow.md#recovering-subscription-creation
[mollie-ids]: ../architecture/mollie.md#which-id-do-i-need
[training-access]: training-access.md
[verification-stack]: ../architecture/payment-workflow.md#payment-verification-call-stack
