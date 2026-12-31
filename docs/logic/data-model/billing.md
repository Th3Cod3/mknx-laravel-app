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
        string creation_status "nullable"
        date creation_start_date "nullable"
        timestamp creation_started_at "nullable"
        int creation_attempts "default 0"
        timestamp last_attempt_at "nullable"
        timestamp next_retry_at "nullable"
        json errors "nullable"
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
| `creation_status` | Nullable string | Local setup state. Existing and imported rows with `NULL` stay outside recovery. |
| `creation_start_date` | Nullable date | Requested `startDate` from the original local expiry. Stays fixed if the grant is extended. |
| `creation_started_at` | Nullable timestamp | Time reserved for the first creation request. Retries never reset the replay window. |
| `creation_attempts` | Unsigned integer default `0` | Creation requests recorded before sending. A crash can leave a counted request that never reached Mollie. Lookups do not count. |
| `last_attempt_at` | Nullable timestamp | When a worker last claimed setup or recovery. A superseded worker cannot save its result. |
| `next_retry_at` | Nullable timestamp | Earliest time to claim work again. `NULL` for completed or stopped attempts. |
| `errors` | Nullable JSON | All recorded setup failures, oldest first. Success preserves the [history][history]. |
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
field was last verified. A scheduled date can extend the first paid grant during
[setup reconciliation][first-date-check]. Each renewal still needs its own verified payment.

The [tracking migration (2026_12_30_030432_add_creation_tracking_to_billing_subscriptions_table.php)][creation-migration] indexes `(creation_status, next_retry_at)` as `subscription_creation_due`.
`pending` waits for a worker, `creating` reserves a request, and `reconciling` checks the remote outcome.
`completed` means the subscription is linked. `failed` records a rejection and `requires_review` stops unsafe
retries. Both leave the paid access grant intact. A date discrepancy can leave `requires_review`
with a saved `provider_subscription_id` and no accepted `provider_next_payment_date`. Check
the linked schedule before taking action. See [recovery criteria and timing][recovery].

[first-date-check]: ../../architecture/payment-workflow.md#checking-the-first-scheduled-charge

> [!CAUTION]
>
> Rolling back the tracking migration removes the attempt history and billing date. Resolve outstanding
> attempts and preserve their details first. Dropping local columns cannot cancel a Mollie subscription.

### Subscription error history

The first payment buys training access immediately. If Mollie accepts the schedule but Laravel loses
the response, another request could create a second schedule. The seven tracking fields preserve the
agreed date, limit retries and let another worker check Mollie before sending anything again.

The model casts `errors` to an array and hides it from serialization. `NULL` means no failure was
recorded. A worker crash or database outage can leave no entry. For example, after a timeout, a
failed lookup and a successful recovery, `creation_status` is `completed` and `errors` still contains:

```json
[
  {"attempt": 1, "attempted_at": "2027-01-15T12:00:00Z", "operation": "create", "reason": "creation_uncertain"},
  {"attempt": 2, "attempted_at": "2027-01-15T12:00:15Z", "operation": "reconcile", "reason": "lookup_failed", "http_status": 503}
]
```

`attempt` numbers recorded failures across all deliveries for the subscription. Each queued job gets
up to four attempts. A new delivery or a manual retry can start another set. The 50-minute window
limits replaying creation requests. A failed lookup can still be retried after that window.

Only creation requests count toward `creation_attempts`. `attempted_at` is the worker's
claim time in UTC. `operation` identifies the failed step: `create` includes a replay, and `reconcile`
includes matching an existing schedule. `http_status` is optional and requires an HTTP error response.
Never store credentials, raw exception messages or request and response bodies here.

| [Reason (SubscriptionCreationError.php)][creation-error] | Meaning |
| --- | --- |
| `creation_uncertain` | The request may have succeeded. Check Mollie before replaying. |
| `lookup_failed` | Laravel could not finish checking existing schedules. |
| `creation_rejected` | Mollie rejected the first request with HTTP 400 or 422. |
| `invalid_creation_details` | Required purchase or billing details are missing or inconsistent. |
| `multiple_matches` | More than one schedule references the purchase. |
| `subscription_mismatch` | Schedule details differ or the next charge date cannot safely determine the first grant's expiry. |
| `no_match_after_replay_window` | No match was found and a replay is no longer safe. |
| `billing_date_passed` | The original first billing date has passed in The Hague. |
| `invalid_remote_subscription` | The schedule lacks an ID or its status is neither active nor pending. |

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
[creation-migration]: ../../../database/migrations/2026_12_30_030432_add_creation_tracking_to_billing_subscriptions_table.php
[recovery]: ../../architecture/payment-workflow.md#recovering-subscription-creation
[history]: #subscription-error-history
[creation-error]: ../../../app/Enums/Billing/SubscriptionCreationError.php
