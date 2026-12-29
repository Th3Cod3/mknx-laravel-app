# Billing customers, subscriptions, and payments

[Data model][data-model] · [Plans and purchases][memberships] · [Training access][access-model]

Start at `billing_subscriptions` to find the payer’s billing profile, the original purchase, and
the most recent renewal details available from Mollie. Check `payment_references` for each charge.

```mermaid
flowchart LR
    accTitle: Color key for billing
    accDescr: Thick purple borders mark billing records. Thin purple marks purchases and blue marks accounts and recipients.
    billing["Billing and payments"] ~~~ sale["Purchases"] ~~~ accounts["Buyers and recipients"]
    style billing fill:transparent,stroke:#8b5cf6,stroke-width:3px
    style sale fill:transparent,stroke:#8b5cf6,stroke-width:2px
    style accounts fill:transparent,stroke:#3b82f6,stroke-width:2px
```

```mermaid
erDiagram
    accTitle: Customers, subscriptions, and individual charges
    accDescr: A payer can fund several subscriptions. A payment can link to the purchase, the subscription, or both.
    direction TB

    %% Billing and payments
    billing_customers {
        uuid id PK
        uuid payer_user_id FK, UK
        string provider_customer_id UK
    }
    billing_subscriptions {
        uuid id PK
        uuid purchase_id FK, UK
        uuid billing_customer_id FK
        string provider_subscription_id UK "nullable"
        string status
        string billing_owner
        decimal provider_amount "nullable"
        char provider_currency "nullable"
        string provider_interval "nullable"
        date provider_next_payment_date "nullable"
        timestamp provider_synced_at "nullable"
    }
    payment_references {
        uuid id PK
        uuid purchase_id FK "nullable"
        uuid billing_subscription_id FK "nullable"
        string provider
        string resource_type
        string provider_resource_id
        text checkout_url "nullable"
        string status
        timestamp confirmed_at "nullable"
    }

    %% Purchases and accounts
    purchases {
        uuid id PK
        uuid person_id FK
    }
    users {
        uuid id PK
    }
    people {
        uuid id PK
    }

    users ||--o| billing_customers : "has billing profile"
    people ||--o{ purchases : "receives"
    billing_customers ||--o{ billing_subscriptions : "pays for"
    purchases ||--o| billing_subscriptions : "has subscription"
    purchases |o--o{ payment_references : "linked directly"
    billing_subscriptions |o--o{ payment_references : "linked via subscription"

    classDef billing stroke:#8b5cf6,stroke-width:3px
    classDef sale stroke:#8b5cf6,stroke-width:2px
    classDef accounts stroke:#3b82f6,stroke-width:2px
    class billing_customers,billing_subscriptions,payment_references billing
    class purchases sale
    class users,people accounts
```

## Trace a renewal to the right member

A guardian pays for two children through one Mollie customer account. A renewal appears for €42.
The customer identifies the payer, but either child could be the recipient.

| Question | Where to look |
| --- | --- |
| Which charge was it? | Match the Mollie payment ID in [payment references][payment-references]. Check the charge’s `status` and `confirmed_at`. |
| Which child does it cover? | Follow `billing_subscription_id` to the subscription, then `purchase_id` to the purchase. Its `person_id` identifies the child. |
| Who pays for that subscription? | Follow `billing_customer_id` to `billing_customers.payer_user_id`. |
| Is €42 the current renewal price? | Compare `provider_amount` and `provider_currency` with the charge. The stored amount may have changed since that payment. |

## Subscription details

`billing_customers.payer_user_id` references `users` and is [unique per payer][customer-uniqueness-migration].
The required `provider_customer_id` is also unique. One billing customer can have several subscriptions.

| `billing_subscriptions` column | Type and constraints | Meaning |
| --- | --- | --- |
| `purchase_id` | Required unique UUID → `purchases` | A purchase has at most one subscription. |
| `billing_customer_id` | Required UUID → `billing_customers` | Customer charged for renewals. |
| `provider_subscription_id` | Nullable unique string | Mollie's subscription identifier, when known. |
| `status` | String default `pending` | Subscription state, separate from individual payment outcomes. |
| `billing_owner` | String default `laravel` | System responsible for managing billing for this subscription. |
| `provider_amount` | Nullable decimal(10,2) | Last known recurring amount. The model returns a two-decimal string. |
| `provider_currency` | Nullable char(3) | Currency of that amount, for example `EUR`. |
| `provider_interval` | Nullable string | Frequency reported by Mollie, for example `1 month`. |
| `provider_next_payment_date` | Nullable date | Next scheduled charge, with no time of day. |
| `provider_synced_at` | Nullable timestamp | When the application recorded a synchronization with Mollie. |

The [Mollie migration][mollie-sync-migration]
adds the five fields from `provider_amount` through `provider_synced_at` without fetching or backfilling data.
Rolling it back drops those fields and their values. The [subscription model][subscription-model]
returns the next payment date and synchronization timestamp as immutable date and date-time objects.

Read each nullable field independently. A missing amount means the amount is unknown, and a missing next
payment date alone does not establish cancellation. A single sync timestamp cannot tell you when each
field was last verified. A scheduled charge does not establish payment or extend access.

## Payment references

`payment_references` identifies a transaction by the unique combination of `provider` (default `mollie`),
`resource_type` (default `payment`), and `provider_resource_id`. Both `purchase_id` and
`billing_subscription_id` are nullable foreign keys. For a payment linked only to a subscription,
follow the subscription's `purchase_id` to find the recipient. `status` defaults to `open`;
`checkout_url` and `confirmed_at` are nullable.

Check `status` and `confirmed_at` for the individual charge. To see the training period it funded,
find the [access grant][access-model] whose `payment_reference_id` matches the payment record's `id`.

[data-model]: readme.md
[memberships]: memberships.md
[access-model]: access.md
[payment-references]: #payment-references
[customer-uniqueness-migration]: ../../../database/migrations/2026_10_09_201000_unique_billing_customer_per_user.php
[mollie-sync-migration]: ../../../database/migrations/2026_12_14_222117_add_mollie_sync_details_to_billing_subscriptions_table.php
[subscription-model]: ../../../app/Models/Billing/BillingSubscription.php
