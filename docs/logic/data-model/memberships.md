# Plans and purchases

[Data model][data-model] · [People and guardians][people] · [Billing][billing]

Start at `purchases` to see what the buyer agreed to for one recipient. Follow `plan_id` to
`plans` to compare those details with the current catalog.

```mermaid
flowchart LR
    accTitle: Color key for plans and purchases
    accDescr: Purple marks plans and purchases. Blue marks buyers and recipients.
    memberships["Plans and purchases"] ~~~ accounts["Buyers and recipients"]
    style memberships fill:transparent,stroke:#8b5cf6,stroke-width:3px
    style accounts fill:transparent,stroke:#3b82f6,stroke-width:2px
```

```mermaid
erDiagram
    accTitle: The catalog and the agreed purchase
    accDescr: Each purchase links one plan, one buyer account, and one recipient profile. It keeps its own price, terms, and access rules.
    direction TB

    %% Plans and purchases
    plans {
        uuid id PK
        string name
        text description "nullable"
        enum kind
        enum audience
        decimal price
        enum currency
        string billing_interval "nullable"
        unsignedInt duration_days "nullable"
        unsignedInt visits "nullable"
        unsignedInt weekly_limit "nullable"
        boolean active
        text terms "nullable"
    }
    checkouts {
        uuid id PK
        uuid buyer_user_id FK
        uuid plan_id FK
        uuid checkout_token
        char submission_signature
    }
    purchases {
        uuid id PK
        uuid checkout_id FK
        unsignedSmallInt checkout_position
        uuid buyer_user_id FK
        uuid person_id FK
        uuid plan_id FK
        string checkout_token UK
        string plan_name
        enum kind
        decimal price
        enum currency
        string billing_interval "nullable"
        unsignedInt duration_days "nullable"
        unsignedInt visits "nullable"
        unsignedInt weekly_limit "nullable"
        string status
        text terms "nullable"
        timestamp terms_accepted_at "nullable"
    }

    %% Buyers and recipients
    users {
        uuid id PK
    }
    people {
        uuid id PK
    }

    users ||--o{ checkouts : submits
    plans ||--o{ checkouts : selects
    checkouts |o--o{ purchases : creates
    plans ||--o{ purchases : "selected for"
    users ||--o{ purchases : "pays for"
    people ||--o{ purchases : "receives"

    classDef memberships stroke:#8b5cf6,stroke-width:3px
    classDef accounts stroke:#3b82f6,stroke-width:2px
    class plans,checkouts,purchases memberships
    class users,people accounts
```

## Check a purchase after a price change

A guardian bought a child’s monthly membership for €40. The gym now lists it for €45. The two
prices can both be correct because the purchase keeps a copy of the original agreement.

| Question | Where to look |
| --- | --- |
| Who bought the membership and who trains? | `purchases.buyer_user_id` identifies the guardian’s account. `person_id` identifies the child. |
| Which price did the buyer accept? | Read `price` and `currency` on the purchase. Compare them with the current values on the linked plan. |
| Which access rules applied? | Check the purchase’s `kind`, `billing_interval`, `duration_days`, `visits`, and `weekly_limit` as applicable. |
| When were the terms accepted? | Read `purchases.terms_accepted_at` alongside the saved `terms`. A missing timestamp leaves the acceptance time unknown. |
| What will the next renewal cost? | Check the [billing record][billing] for the last known provider amount. The catalog price alone cannot answer this. |

## Defaults and constraints

The [checkout migration][checkouts] makes the submission token unique per buyer. The signature binds the
reviewed terms to the ordered recipients. Each new purchase has a unique position in its checkout.
Resuming a purchase preserves its checkout and Mollie return URL. A submission that only resumes
payments creates no purchases. Closed purchases stay linked and are skipped during payment.

Plans and purchases store prices as `decimal(10,2)`. The catalog defaults to `EUR` and new plans default
to inactive. Each purchase must specify its currency, starts with status `pending` by default, and
has a unique `checkout_token`. The [terms migration][terms-migration] adds the optional agreement text
to both tables and the acceptance timestamp to purchases.

[data-model]: readme.md
[people]: people.md
[billing]: billing.md
[checkouts]: ../../../database/migrations/2027_01_01_160804_create_checkouts_table.php
[terms-migration]: ../../../database/migrations/2026_10_09_202000_add_purchase_terms.php
