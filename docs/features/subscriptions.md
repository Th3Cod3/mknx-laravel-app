# Membership subscriptions with Mollie

## First payment: start the subscription

The payer and the member can be different people. For example, a guardian pays for a child.
Laravel checks the guardian’s Mollie customer and grants the paid period to the child.

1. **Verify the charge.** After a webhook, Laravel fetches the payment from Mollie. The amount
   and currency must match the saved purchase, and the customer must match the payer.
2. **Grant the paid period.** Laravel confirms the first payment, marks the purchase paid and
   saves the first month or year of access together with a pending subscription.
3. **Set up future charges.** Laravel asks Mollie to start the schedule at the end of the paid
   period. If setup is interrupted, the member keeps that period. Avoid paying again.

Processing later renewal payments requires separate support. Keep live recurring billing disabled
until renewal processing, scheduled recovery and staff procedures are available.

### When two first payments succeed

Repeated notifications for the same charge are safe. If a different first payment succeeds after the purchase
closed or while the member has an active or pending subscription, Laravel logs a warning and flags the payment `requires_review`. It creates
no additional subscription or access period. Compare both payment IDs with the subscription in Mollie
before deciding whether to refund the extra charge manually.

## What to check when access is missing

Check `creation_status` first. If it is `completed` and `provider_subscription_id` is present,
the schedule was linked. Earlier [setup errors][setup-errors] can remain after recovery. Check
the current subscription status separately before assuming it is still active.

For `reconciling`, check `next_retry_at` and the queue. For `failed` or `requires_review`, ask an
authorized operator to compare the latest reason and UTC time with the payer's schedules in Mollie.
Follow the [recovery checks][recovery] before retrying. Keep the paid period and avoid a second payment.

| Question | Where to look |
| --- | --- |
| Who paid and who should train? | Check the buyer and recipient on the purchase. |
| Did Laravel confirm the charge? | Find the [payment ID][verification] and check `confirmed_at` on that attempt. |
| When can the member train? | Check the linked grant’s start and end dates under the recipient’s name. |
| Did Mollie create the schedule? | Check `provider_subscription_id`, `creation_status`, `errors` and `next_retry_at` on the subscription. Follow the [recovery checks][recovery] before retrying. |

[verification]: payment-verification.md#what-is-a-payment-id-and-where-can-i-find-it
[recovery]: ../architecture/payment-workflow.md#recovering-subscription-creation
[setup-errors]: ../logic/data-model/billing.md#subscription-error-history
