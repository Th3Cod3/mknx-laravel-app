# People, accounts, and guardians

[Data model][data-model] · [Plans and purchases][memberships] · [Billing][billing]

Start at `people` to find the member who trains. A child can have a profile without a login.
Follow `guardianships` to find the adults linked to that child, or `purchases` to find who paid.

```mermaid
flowchart LR
    accTitle: Color key for people and guardians
    accDescr: Blue marks people, accounts, and guardianships. Purple marks purchases and subscriptions.
    accounts["People and accounts"] ~~~ billing["Purchases and billing"]
    style accounts fill:transparent,stroke:#3b82f6,stroke-width:3px
    style billing fill:transparent,stroke:#8b5cf6,stroke-width:2px
```

```mermaid
erDiagram
    accTitle: People, logins, and family relationships
    accDescr: Two people form a guardianship. A purchase links the buyer’s account to the recipient’s profile and an optional subscription.
    direction TB

    %% People and accounts
    people {
        uuid id PK
        string first_name
        string last_name
        string email "nullable"
        string provisional_email UK "nullable"
        string type
        string identity_review_status
    }
    guardianships {
        uuid id PK
        uuid guardian_person_id FK
        uuid child_person_id FK
    }
    users {
        uuid id PK
        uuid person_id FK, UK "nullable"
    }

    %% Purchases and subscriptions
    purchases {
        uuid id PK
        uuid buyer_user_id FK
        uuid person_id FK
    }
    billing_subscriptions {
        uuid id PK
        uuid purchase_id FK, UK
    }

    people |o--o| users : "has login"
    people ||--o{ guardianships : "is guardian"
    people ||--o{ guardianships : "is child"
    users ||--o{ purchases : "pays for"
    people ||--o{ purchases : "receives"
    purchases ||--o| billing_subscriptions : "has subscription"

    classDef accounts stroke:#3b82f6,stroke-width:3px
    classDef billing stroke:#8b5cf6,stroke-width:2px
    class people,guardianships,users accounts
    class purchases,billing_subscriptions billing
```

## Find the payer for a child’s membership

A child has two guardians. One bought the membership. Start with the child’s profile to find the
right purchase, even if the same adult pays for several children.

| Question | Where to look |
| --- | --- |
| Who are the guardians? | Match `guardianships.child_person_id` to the child’s `id`. Each `guardian_person_id` leads to another row in `people`. |
| Which purchases belong to the child? | Match `purchases.person_id` to the child’s `id`. |
| Which account paid? | Follow the selected purchase’s `buyer_user_id` to `users`. Its `person_id` links to the payer’s profile when available. |
| Which subscription covers the child? | Match `billing_subscriptions.purchase_id` to the selected purchase’s `id`. |

[`Person::billingSubscriptions()`][person-model] follows the recipient’s purchases. A guardian’s own
subscriptions therefore exclude memberships they purchased for their children.

## Profile and family records

`people.type` defaults to `member` and `identity_review_status` to `clear`. Several profiles can share
an email address. A non-null `provisional_email` must be unique.

Each guardian and child pair can appear only once. Deleting either profile removes that link.
If a deleted profile had a login, the account remains and its `person_id` becomes null.

[data-model]: readme.md
[memberships]: memberships.md
[billing]: billing.md
[person-model]: ../../../app/Models/Members/Person.php
