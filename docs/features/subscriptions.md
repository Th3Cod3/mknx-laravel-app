# Membership subscriptions with Mollie

## Choose how often to bill

In the membership editor, choose a recurring membership. Enter a whole number under **Bill every**
and select **Days** (1–365), **Weeks** (1–52) or **Months** (1–12) as the **Billing unit**.
The price covers one interval. For example, €40 every four weeks means a charge every 28 days.
For the gym’s original monthly schedule, choose **1** and **Months**. For annual billing, choose **12** and **Months**.

The [Mollie interval limits][interval-limits] apply when saving the plan. Changing the interval
affects new purchases. Existing purchases keep their agreed schedule.

[interval-limits]: https://docs.mollie.com/reference/create-subscription

## Confirm the first scheduled charge

Laravel grants the purchased interval before contacting Mollie. If setup fails or Mollie omits
`nextPaymentDate`, the member keeps that period. When creating or recovering the subscription,
Laravel checks the returned date against the requested `startDate`. If Mollie reports a different
start date, staff must review the schedule even when no next payment date is available.

Before the original expiry, Laravel can extend the first grant to midnight in The Hague on the
confirmed charge date. The delay must be at most three calendar days and less than one full
billing interval. For example, a daily plan cannot automatically gain another day.

An invalid, earlier or excessively late date flags the subscription `requires_review`. Laravel
also flags a proposed extension after expiry or after staff changed the expiry. It keeps the
existing access and Mollie subscription ID so staff can check the schedule without creating another one.

For example, if the original expiry is 15 February and Mollie confirms 16 February for a monthly
plan, the member can train on 15 February too. If Mollie returns 19 February, keep the original
expiry and review the four-day difference. Compare the requested date, Mollie's current schedule
and the member's recorded expiry before changing access.

## Resume a checkout or switch plans

If the price, billing schedule, access rules or terms change before you submit, review the updated plan
and accept it again. A later catalog edit leaves the terms of a saved purchase intact.

For siblings, each child has a separate purchase. A retry keeps the original order, including any resumed
purchase. For a mix of new and resumed payments, choose a pending payment on the dashboard.

Each member can have one recurring checkout or active or pending subscription at a time.
A guardian can still pay for several children, and each child has a separate checkout.

You cannot combine a fixed-duration membership and a recurring subscription for the same member.

While a fixed-duration membership is active, you can buy another fixed-duration period to extend it.
To buy a recurring subscription, wait until the last paid period expires. You cannot schedule the switch in advance.

To switch the other way, wait until the subscription ends and its last paid period expires.
A pending subscription also blocks a fixed-duration purchase. Stamp cards are independent.

If a conflicting payment succeeds through an earlier checkout link, staff must
review the charge. It does not grant another membership. Contact the gym before paying again.

The original payer can resume a pending checkout for the same plan with unchanged terms.
Cancel the unpaid checkout before switching plans.

## First payment: start the subscription

The payer and the member can be different people. For example, a guardian pays for a child.
Laravel checks the guardian’s Mollie customer and grants the paid period to the child.

1. **Verify the charge.** After a webhook, Laravel fetches the payment from Mollie. The amount
   and currency must match the saved purchase, and the customer must match the payer.
2. **Grant the paid period.** Laravel confirms the first payment, marks the purchase paid and
   saves the first billing interval of access together with a pending subscription.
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

## Check subscription details in Mollie

[SyncSubscriptions.php][sync] uses [Get subscription][1] to preview the current status, amount, currency,
interval and next payment date. Outside migration mode, with a live API key, `php artisan billing:sync-subscriptions` checks both
origins without prompting. A test key checks Laravel subscriptions only. WordPress imports require a live key.

```bash
php artisan billing:sync-subscriptions --origin
php artisan billing:sync-subscriptions --user
php artisan billing:sync-subscriptions --origin=laravel --user="Alex Smith"
php artisan billing:sync-subscriptions --origin=wordpress --user=buyer@example.test
php artisan billing:sync-subscriptions --subscription=sub_example --apply
```

Use `--origin` without a value to choose WordPress or Laravel. Origin refers to where the purchase began,
even after a transfer. Use `--user` without a value to search by name or email and select the buyer,
including a parent who paid for a child. Filters combine. For scripts, supply explicit values and
`--no-interaction`. An ambiguous buyer search then fails instead of selecting an account.

With `APP_MIGRATION_MODE=true`, use `--origin=wordpress` and a live key. Only subscriptions still managed
by WordPress are checked. Preview before using `--apply`:

```bash
php artisan billing:sync-subscriptions --origin=wordpress --no-interaction
php artisan billing:sync-subscriptions --origin=wordpress --apply --no-interaction
```

In migration mode, `--apply` also saves verified payments and updates held training periods. It does not
activate access, change purchase terms or write to Mollie. Outside migration mode only subscription details
and the verification timestamp are refreshed. A failed check or multiple active subscriptions for one member
return a nonzero exit code. Other verified updates can still be saved.

[verification]: payment-verification.md#what-is-a-payment-id-and-where-can-i-find-it
[recovery]: ../architecture/payment-workflow.md#recovering-subscription-creation
[setup-errors]: ../logic/data-model/billing.md#subscription-error-history
[1]: https://docs.mollie.com/reference/get-subscription
[sync]: ../../app/Console/Commands/Billing/SyncSubscriptions.php
