# When is training access active?

A membership or stamp card gives a member a period of training access. The application calls each
period a **grant** and checks it separately. If a member has an expired stamp card and a current
membership, the card can be inactive while the membership is still active.

Start with the person who will train. If a guardian paid for a child's membership, check the child's
access. The guardian's own membership has no effect on whether the child's grant is active.

## Which days count?

The gym in The Hague uses **Europe/Amsterdam** time. New paid access starts as soon as payment
is confirmed, unless it extends an existing period. The first local date counts as day one,
even for an evening purchase. Summer and winter clock changes do not change the number of dates.

A 30-day pass activated on 1 June at 18:00 is valid through **30 June**. It expires at midnight
as 1 July begins. If the member bought another 30 days in advance, that period runs from 1 July
through 30 July. A subscription covers the agreed number of days, weeks or months.
Each week counts as seven local dates. For months, use the same day in the target month
or its last day if that date does not exist.

For example, a monthly membership confirmed on 31 January 2027 initially covers training through
27 February. If Mollie confirms the first charge for 1 March instead of 28 February and the
[first charge checks][first-charge] pass, the member can also train on 28 February. Access ends
at midnight as 1 March begins. The new date alone grants no renewal.

Staff can adjust an expiry. If that expiry differs from the original one, Laravel leaves it in
place and flags any proposed automatic extension for review.

[first-charge]: subscriptions.md#confirm-the-first-scheduled-charge

## How the application checks a grant

1. **Has it started?** Access becomes active at the exact start time if the other checks pass.
2. **Has it expired?** Access stops at the exact end time. If there is no end time, this check passes.
3. **Are there visits left?** If the grant tracks a balance, it needs at least one visit. If it has no visit limit,
   this check passes. A balance of zero means the visits have run out.

```mermaid
flowchart TD
    accTitle: How the application checks training access
    accDescr: A grant must have started, must still be in date, and must have visits left if it tracks a balance.
    start{"Has the grant started?"} -->|No| future["Inactive: starts later"]
    start -->|Yes| expiry{"Has the end time been reached?"}
    expiry -->|Yes| expired["Inactive: expired"]
    expiry -->|No or no end time| visits{"Are visits unlimited or above zero?"}
    visits -->|No| empty["Inactive: no visits left"]
    visits -->|Yes| active["Active grant"]

    classDef check fill:#ede9fe,stroke:#7c3aed,color:#2e1065
    classDef success fill:#dcfce7,stroke:#15803d,color:#052e16
    classDef stopped fill:#fef3c7,stroke:#b45309,color:#451a03
    class start,expiry,visits check
    class active success
    class future,expired,empty stopped
```

## When one period follows another

A stamp card is valid through 30 June and has two visits left. A membership starts on 1 July.
The member can use the card on 30 June. From 1 July only the membership is active.

```mermaid
gantt
    accTitle: Training access at the end of June
    accDescr: The stamp card covers the last two days of June and the membership covers the first two days of July.
    dateFormat YYYY-MM-DD
    axisFormat %d %b
    tickInterval 1day
    todayMarker off

    Stamp card active   :card, 2026-06-29, 2026-07-01
    Membership active   :membership, 2026-07-01, 2026-07-03
```

The chart shows two days on either side of the change.

Here’s how the same check applies to individual grants:

| What the member has | Status on 1 July | Why |
| --- | --- | --- |
| A membership that starts tomorrow | Inactive | The start time is still ahead. |
| A membership that started at midnight with no visit limit | Active | The first day has begun. |
| A stamp card valid all day with one visit left | Active | One visit is enough. |
| A stamp card valid through 30 June with two visits left | Inactive | Unused visits do not extend the expiry date. |
| A stamp card with no expiry date and zero visits left | Inactive | The member has used every visit. |

## Does active access mean the member has classes left this week?

No. This check only looks at the access period and remaining visits. It does not count classes
attended this week or check a weekly allowance. For example, an active membership that allows two
classes per week can still appear active after the member has attended twice.

For the underlying records and exact conditions, see the [training access data model][access-model].

[access-model]: ../logic/data-model/access.md
