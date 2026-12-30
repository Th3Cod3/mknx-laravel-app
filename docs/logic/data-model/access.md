# Training access and adjustments

[Data model][data-model] · [People and guardians][people] · [Payment references][payment-references]

Start at `access_grants` to see who can train and for how long. Follow `payment_reference_id` back
to the charge or follow the grant’s `id` forward to its adjustment history.

```mermaid
flowchart LR
    accTitle: Color key for the training access diagram
    accDescr: Green borders mark access and adjustments, purple marks purchases and billing, and blue marks members and staff.
    access["Access and adjustments"] ~~~ billing["Purchases and billing"] ~~~ accounts["Members and staff"]
    style access fill:transparent,stroke:#16a34a,stroke-width:3px
    style billing fill:transparent,stroke:#8b5cf6,stroke-width:2px
    style accounts fill:transparent,stroke:#3b82f6,stroke-width:2px
```

```mermaid
erDiagram
    accTitle: Training access and adjustments
    accDescr: A payment can fund one grant for a member. Staff adjustments reference that grant and the staff account.
    direction TB

    %% Training access
    access_grants {
        uuid id PK
        uuid person_id FK
        uuid purchase_id FK "nullable"
        uuid payment_reference_id FK, UK
        enum kind
        unsignedInt remaining_visits "nullable"
        unsignedInt weekly_limit "nullable"
        timestamp starts_at
        timestamp ends_at "nullable"
    }
    access_adjustments {
        uuid id PK
        uuid access_grant_id FK
        uuid staff_user_id FK
        int visit_delta "nullable"
        timestamp new_ends_at "nullable"
        string reason
    }

    %% Purchases and billing
    purchases {
        uuid id PK
        uuid person_id FK
        uuid buyer_user_id FK
    }
    billing_subscriptions {
        uuid id PK
        uuid purchase_id FK, UK
        string provider_subscription_id UK "nullable"
    }
    payment_references {
        uuid id PK
        uuid purchase_id FK "nullable"
        uuid billing_subscription_id FK "nullable"
        string provider
        string resource_type
        string provider_resource_id
        string status
        timestamp confirmed_at "nullable"
    }

    %% Members and staff
    people {
        uuid id PK
    }
    users {
        uuid id PK
    }

    purchases ||--o| billing_subscriptions : "has subscription"
    purchases |o--o{ payment_references : "linked directly"
    billing_subscriptions |o--o{ payment_references : "linked via subscription"
    payment_references ||--o| access_grants : "funds"
    purchases |o--o{ access_grants : "linked directly"
    people ||--o{ access_grants : "receives"
    access_grants ||--o{ access_adjustments : "has changes"
    users ||--o{ access_adjustments : "records as staff"

    classDef access stroke:#16a34a,stroke-width:3px
    classDef billing stroke:#8b5cf6,stroke-width:2px
    classDef accounts stroke:#3b82f6,stroke-width:2px
    class access_grants,access_adjustments access
    class purchases,billing_subscriptions,payment_references billing
    class people,users accounts
```

## Trace a payment to a member’s access

A guardian buys a stamp card for a child. Later, a staff member restores one visit that was deducted
by mistake. Starting with the Mollie payment ID, you can trace the original grant and the correction.

| Question | Where to look |
| --- | --- |
| Which charge was it? | In `payment_references`, filter by `provider = mollie` and `resource_type = payment`. Match `provider_resource_id` to the Mollie payment ID. |
| Did it fund a grant? | Match the payment’s local `id` to `access_grants.payment_reference_id`. At most one grant can match. |
| Who paid? | Follow `payment_references.purchase_id` to the purchase. Its `buyer_user_id` identifies the guardian’s account. |
| Who received the visits? | The `person_id` on both the purchase and the grant identifies the child. |
| Who corrected the balance? | Find the grant’s `access_adjustments` by `access_grant_id`. Each entry identifies the staff member (`staff_user_id`) and gives the required `reason`. |

The grant holds the current visit balance in `remaining_visits`. Each adjustment records the change in `visit_delta`:
`+1` restores a visit and `-1` removes one. An expiry change records the new end time in `new_ends_at`.

## Active grant rules

See the [training access guide][training-access] for the decision chart and examples.

[`AccessGrant::active()`][access-grant] evaluates all three conditions
against the same instant:

1. `starts_at` is at or before that instant. The start is inclusive.
2. `ends_at` is null or in the future. The end is exclusive.
3. `remaining_visits` is null or greater than zero. Null means no visit balance limits this grant.

New paid grants count the first local date as day one. Store the midnight after the last valid
date in `Europe/Amsterdam` as a UTC instant. For example, access through 30 June ends on
30 June at 22:00 UTC. A grant with zero visits is inactive even if it
has no end date. The scope does not check the nullable `weekly_limit` or attendance history, so an
active grant alone cannot establish eligibility for a particular class.

[data-model]: readme.md
[people]: people.md
[payment-references]: billing.md#payment-references
[training-access]: ../../features/training-access.md
[access-grant]: ../../../app/Models/Members/AccessGrant.php
