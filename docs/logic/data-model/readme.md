# Data model by domain

Use this reference to trace a membership from the person who paid to the person who can train.
It describes the Laravel tables defined by the [gym purchase migration][purchase-migration]
and the migrations linked in each domain. The [domain ER diagrams][domain-er-diagrams] show proposed designs.

## Which record answers the question?

| Domain | Question | Tables |
| --- | --- | --- |
| [People][people] | How are a child, their guardians, and their login accounts linked? | `people`, `users`, `guardianships` |
| [Memberships][memberships] | What does the gym offer today, and what did the buyer agree to? | `plans`, `purchases` |
| [Billing][billing] | Who pays, and what renewal amount and date did Mollie last report? | `billing_customers`, `billing_subscriptions` |
| [Payments][payment-references] | Was a specific charge confirmed? | `payment_references` |
| [Training access][access-model] | Can the member use this grant now, and who adjusted it? | `access_grants`, `access_adjustments` |

## Example: three prices for one membership

A guardian buys a child's membership for €40. The gym later raises the catalog price to €45.
The purchase still records €40. If Mollie confirms a €42 renewal for that subscription, `provider_amount`
can record `42.00`. Only the payment record can tell you whether that renewal was paid.

## Reading the diagrams

Start with the tables outlined in a heavier border. They belong to the page’s main domain.
The lighter outlines show related tables with only the columns needed to follow the example.

The domain tables use UUID primary keys. Provider identifiers are strings issued by Mollie. Foreign keys
refer to the target table's `id` unless stated otherwise.

The model tests cover [relationships and keys][uuid-test],
[subscription fields][billing-subscription-test], and
[grant boundaries][access-grant-test].

[purchase-migration]: ../../../database/migrations/2026_10_09_200000_create_gym_purchase_tables.php
[domain-er-diagrams]: ../domain-er-diagrams.md
[people]: people.md
[memberships]: memberships.md
[billing]: billing.md
[payment-references]: billing.md#payment-references
[access-model]: access.md
[uuid-test]: ../../../tests/Feature/Models/UuidTest.php
[billing-subscription-test]: ../../../tests/Feature/Models/BillingSubscriptionTest.php
[access-grant-test]: ../../../tests/Feature/Models/AccessGrantTest.php
