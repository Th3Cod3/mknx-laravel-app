# MKNX gym management — proposed domain ER diagrams

These diagrams translate the [product specification][product-specification] and
[implementation plan][implementation-plan] into **conceptual design candidates**. They are not the current Laravel
database schema, nor a copy of the WordPress or Mollie Forms schema. `users` represents the existing Laravel users table;
gym-specific entities, fields, and constraints still require design and the live-system audit. Entity names and keys are
illustrative, not migration instructions.

User and domain model identifiers use UUIDv7. Permissions, roles, passkeys, and activity-log entries use integer IDs,
while their user/domain references remain UUIDs. Provider references keep the provider's original format;
Laravel infrastructure tables retain framework-managed keys.

The same table name refers to the same concept across diagrams. `||` means exactly one, `o|` zero or one, and `o{` zero
or many. Relationships show intended ownership; the notes below each diagram capture rules that cannot be expressed by
an ER diagram alone.

## People and access

```mermaid
erDiagram
    people o|--o| users : has_login
    people ||--o{ guardianships : acts_as_guardian
    people ||--o{ guardianships : is_child
    people ||--o{ purchases : makes
    people ||--o{ attendances : records
    users ||--o{ access_adjustments : performs
    users o|--o{ activity_log : causes

    users {
        uuid id PK
        uuid person_id FK
        string email
    }
    people {
        uuid id PK
        string type
        string email
        string provisional_email
        string identity_review_status
        string identification_code
    }
    guardianships {
        uuid id PK
        uuid guardian_person_id FK
        uuid child_person_id FK
    }
    purchases {
        uuid id PK
        uuid person_id FK
    }
    attendances {
        uuid id PK
        uuid person_id FK
    }
    access_adjustments {
        uuid id PK
        uuid staff_user_id FK
    }
    activity_log {
        int id PK
        string subject_type
        uuid subject_id
        string causer_type
        uuid causer_id
    }
```

`people` represents individuals, including members and other person types such as prospects or instructors. `type`
identifies their gym role; its allowed values and whether one person can have multiple roles still need a decision. A
guardian can also be a member with their own access: guardianship is a relationship to a child, not an exclusive person
type. Each `guardianships` row links a guardian and child by their separate person IDs; prevent duplicate pairs and
authorize management of the child's access through this relationship.
`users.person_id` is nullable and unique when set, so a person can exist without a login and a user may exist without
a person record. Each linked user refers to one person, and each person has at most one linked user. Staff actions require
an authorized user; member-only purchases and check-ins require an eligible person type and the relevant access. A user
link alone does not grant it. `people.email` preserves the real submitted email and can repeat across person records.
When an email matches an existing record, create a separate person, flag it for review, and assign a prefixed
`provisional_email` for internal tracking. Never use the placeholder for delivery or login. Do not link
an account to an existing person solely by email; an admin must verify identity first, recording their decision in the
activity log. A child may have their own account once verified, while the guardian relationship remains independent.
The identification code and barcode display remain product decisions.

## Classes and timetable

```mermaid
erDiagram
    classes ||--|{ class_slots : schedules
    class_slots ||--o{ class_sessions : occurs_as
    class_sessions ||--o{ attendances : receives

    classes {
        uuid id PK
        string name
        string description
        string image_path
        boolean is_public
    }
    class_slots {
        uuid id PK
        uuid class_id FK
        int weekday
        time starts_at
        time ends_at
    }
    class_sessions {
        uuid id PK
        uuid class_slot_id FK
        date session_date
        datetime starts_at
    }
    attendances {
        uuid id PK
        uuid class_session_id FK
    }
```

A slot is a recurring weekly meeting time; a session identifies one occurrence on a specific date. Sessions could be
stored or resolved from slots at check-in time; that choice is still open. Attendance must identify the specific
occurrence, so two sessions of the same class on one day remain distinct. The public timetable excludes classes no
longer offered. Timetable timezone and handling of schedule changes still need definition.

## Plans, purchases, and access

```mermaid
erDiagram
    plans ||--o{ purchases : selected_for
    people ||--o{ purchases : makes
    purchases o|--o{ payment_references : paid_by
    billing_subscriptions o|--o{ payment_references : renewed_by
    payment_references ||--o| subscription_periods : grants
    payment_references ||--o| class_cards : grants
    people ||--o{ subscription_periods : holds
    people ||--o{ class_cards : holds
    subscription_periods ||--o{ access_adjustments : adjusted_by
    class_cards ||--o{ access_adjustments : adjusted_by

    plans {
        uuid id PK
        string kind
        string name
        int duration_days
        int weekly_limit
        int included_visits
    }
    purchases {
        uuid id PK
        uuid person_id FK
        uuid plan_id FK
        string status
    }
    payment_references {
        uuid id PK
        uuid purchase_id FK
        uuid billing_subscription_id FK
        string provider
        string provider_account
        string resource_type
        string provider_resource_id
        string status
        datetime confirmed_at
    }
    subscription_periods {
        uuid id PK
        uuid person_id FK
        uuid payment_reference_id FK
        datetime starts_at
        datetime ends_at
        int weekly_limit
    }
    class_cards {
        uuid id PK
        uuid person_id FK
        uuid payment_reference_id FK
        int remaining_visits
        datetime expires_at
    }
    billing_subscriptions {
        uuid id PK
        string provider_subscription_id
    }
    access_adjustments {
        uuid id PK
        uuid staff_user_id FK
        uuid subscription_period_id FK
        uuid class_card_id FK
        string reason
        datetime created_at
    }
```

`plans.kind` distinguishes subscription from class card; the applicable allowance, duration, and visits depend on the
kind. An unlimited subscription has no weekly cap. Only a confirmed paid payment or renewal grants access; an
idempotency key must distinguish provider, provider account, resource type (payment is not order), and stable provider
resource ID. One confirmed event grants its entitlement at most once. `payment_references.purchase_id` can be null for a
renewal without a Laravel purchase; `billing_subscription_id` can be null for a one-off payment. Periods represent paid
subscription coverage, including fixed-duration purchases and renewals; a later fixed-duration purchase extends existing
unexpired access. Class cards retain separate expiries even when their visits are shown as an aggregate balance. An
adjustment targets the affected period or card and records the balance change and reason. Use
`spatie/laravel-activitylog` for its change history and actor; the adjustment record itself determines the access
effect. Rules for refunds, failed renewals, cancellation, grace periods, and plan changes are still undecided.

## Attendance and corrections

```mermaid
erDiagram
    people ||--o{ attendances : checks_in
    class_sessions ||--o{ attendances : receives
    subscription_periods ||--o{ attendances : covers
    class_cards ||--o{ attendances : supplies_visit
    attendances o|--o{ activity_log : changes_recorded_in
    users o|--o{ activity_log : causes

    attendances {
        uuid id PK
        uuid person_id FK
        uuid class_session_id FK
        uuid subscription_period_id FK
        uuid class_card_id FK
        datetime checked_in_at
        string status
    }
    activity_log {
        int id PK
        string subject_type
        uuid subject_id
        string causer_type
        uuid causer_id
        string event
        string description
        json properties
        datetime created_at
    }
```

Each attendance record belongs to one eligible person and one session. Exactly one of its coverage references applies:
subscription or class card. A person cannot have two active check-ins for the same session; enforce this together with
visit consumption in a transaction. Use a valid subscription first, then the soonest-expiring valid card when the weekly
allowance is exhausted. Removing card-funded attendance restores one visit to that same card. Use
`spatie/laravel-activitylog` to record changes and corrections with the actor, reason, and before/after values. The
`activity_log` relationships above represent polymorphic subject and causer links, not conventional foreign keys;
attendance and class-card balances remain the source of truth. Weekly reset day and timezone still need a decision.

## Billing customers and recurring subscriptions

```mermaid
erDiagram
    people ||--o{ billing_customers : owns
    billing_customers ||--o{ billing_subscriptions : has
    plans ||--o{ billing_subscriptions : defines_access
    billing_subscriptions o|--o{ payment_references : renewed_by
    purchases o|--o{ payment_references : paid_by

    billing_customers {
        uuid id PK
        uuid person_id FK
        string provider
        string provider_account
        string provider_customer_id
    }
    billing_subscriptions {
        uuid id PK
        uuid billing_customer_id FK
        uuid plan_id FK
        string provider_subscription_id
        string status
        string billing_owner
    }
    payment_references {
        uuid id PK
        uuid purchase_id FK
        uuid billing_subscription_id FK
        string provider
        string provider_account
        string resource_type
        string provider_resource_id
        string status
        datetime confirmed_at
    }
    people {
        uuid id PK
    }
    plans {
        uuid id PK
    }
    purchases {
        uuid id PK
    }
```

These are Laravel-owned billing tables, not WordPress or Mollie Forms tables. A migrated subscription stores its Mollie
customer and subscription IDs under the correct provider account. Store provider IDs as references, not as foreign keys
to the old plugin; do not create another Mollie subscription just to import the record. Require verified person and plan
mapping before migrated payments grant access, and keep unmatched cases unavailable for member access until resolved.
Uniquely identify a billing customer by provider, provider account, and customer ID; identify a subscription by its
customer and provider subscription ID. Uniquely identify each payment or order by provider, account, resource type, and
resource ID.
`billing_owner` identifies the system responsible for charging and managing each subscription. Migrating the data into
Laravel does not by itself transfer that responsibility from Mollie Forms. Confirmed renewal payments, including those
without a Laravel purchase, can be linked to the subscription and grant a paid period once. The billing-owner handover,
if any, remains a separate decision.

[product-specification]: product-specification.md
[implementation-plan]: implementation-plan.md
