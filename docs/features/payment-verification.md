# When does a Mollie payment grant training access?

A member gets a training period once Laravel verifies a paid charge and records an access grant.

If a guardian paid for a child, look for the grant under the child’s name.

This guide covers one-time purchases and the first payment of a subscription. Later subscription charges
require separate renewal processing.

## Where to start

- **Paid but still waiting for access?** Do not pay again. [Find the payment ID][find-id]
  and ask staff to [check when the member’s access starts][period].
- **Checkout stopped halfway through?** [Check whether to wait or try again][retry-payment].
  If you want a different plan, see [when you can cancel an unpaid subscription checkout][cancel-checkout].
- **Two charges on the statement?** [Compare the payment IDs, members and dates][two-charges]
  before deciding whether a charge is a duplicate.
- **The first payment succeeded but the next charge is missing?** [Check whether Mollie already
  has a renewal schedule][missing-renewals] before starting another checkout.

[find-id]: #what-is-a-payment-id-and-where-can-i-find-it
[retry-payment]: #should-i-try-to-pay-again
[cancel-checkout]: #can-i-cancel-an-unpaid-subscription-checkout
[missing-renewals]: #what-if-payment-succeeded-but-renewals-are-missing

## What is a payment ID and where can I find it?

A payment ID identifies one payment attempt. Look for `tr_…` in the Mollie Dashboard or ask staff
to look it up using the date, amount and plan name. See [which Mollie ID to use][mollie-ids].

## Should I try to pay again?

**If Mollie shows a successful charge, do not pay again.** Give staff the payment ID, date and
amount. Staff should check the [payment and access grant][period] and [queued verification][job-checks]
before suggesting another payment. A delayed confirmation can still arrive after you close the browser.

On the payment screen, check **Access for**, the amount and, for a subscription, the billing interval.
The verified buyer can select **Continue to secure payment** to open Mollie. If the connection fails
before checkout opens, retry the same purchase later. If you already authorized payment, wait for
confirmation or ask staff to check it first.

If the site says **This payment requires staff review**, contact staff before trying again.
Your subscription checkout stays reserved. You cannot resume or cancel it until staff resolve
the issue, even if Mollie still shows an open payment.

```mermaid
flowchart TD
    accTitle: Should the buyer retry a payment?
    accDescr: Wait for uncertain or processing payments. Resume an open payment or retry a confirmed failed attempt according to the purchase type.
    check{"What does Mollie show?"}
    check -->|Paid| paid["Check access with staff if missing"]
    check -->|Pending, authorized or unknown| wait["Wait for confirmation or ask staff"]
    check -->|Open| resume["Continue the same checkout"]
    check -->|Failed, expired or canceled| kind{"First subscription payment?"}
    kind -->|Yes| fresh["Start a new checkout once the old one closes"]
    kind -->|No| retry["Retry the same one-time purchase"]
    classDef decision fill:transparent,stroke:#8b5cf6,stroke-width:3px
    classDef proceed fill:transparent,stroke:#3b82f6,stroke-width:3px
    classDef verify fill:transparent,stroke:#d97706,stroke-width:3px
    class check,kind decision
    class resume,fresh,retry proceed
    class paid,wait verify
```

For example, if a stamp card payment expired and the site missed the notification, continuing
the same purchase checks Mollie and opens a replacement payment. If the first attempt was paid,
Laravel confirms it instead. The member gets one grant for that charge.

## Can I cancel an unpaid subscription checkout?

The original buyer can select **Cancel unpaid checkout**, then **Confirm cancellation**. If no
payment has started, cancellation is immediate. Otherwise Laravel checks Mollie and only requests
cancellation for an open payment that Mollie allows it to cancel. If the result is uncertain, the
checkout stays reserved. Wait or contact staff before choosing another plan.

This action applies only to a pending subscription checkout. It cannot cancel a one-time purchase,
end an active subscription or refund a charge.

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
    match -->|No| stop["Mismatch: no new access"]
    match -->|Yes| done{"Already confirmed or flagged for review?"}
    done -->|Yes| unchanged["Keep existing access unchanged"]
    done -->|No| paid{"Has Mollie confirmed payment?"}
    paid -->|No| unpaid["Record status without granting access"]
    paid -->|Yes| kind{"First subscription payment?"}
    kind -->|No| grant["Confirm payment and grant access to the member"]
    kind -->|Yes| payer{"Does the Mollie customer match the payer?"}
    payer -->|No| stop
    payer -->|Yes| eligible{"Purchase pending and no active or pending subscription for this member?"}
    eligible -->|No| review["Flag the charge for manual review without granting access"]
    eligible -->|Yes| closed{"Attempt already failed, expired or canceled?"}
    closed -->|Yes| unchanged
    closed -->|No| subscribe["Confirm payment, grant access and save the first billing date"]
    subscribe --> setup["Create or recover the schedule and check the first charge date"]

    classDef check fill:transparent,stroke:#8b5cf6,stroke-width:3px
    classDef success fill:transparent,stroke:#16a34a,stroke-width:3px
    classDef attention fill:transparent,stroke:#d97706,stroke-width:3px
    class charge,match,done,paid,kind,payer,eligible,closed,setup,unchanged check
    class subscribe,grant success
    class unpaid,review attention
    style stop fill:transparent,stroke:#ef4444,stroke-width:3px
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
