# When is training access active?

A membership or stamp card gives a member a period of training access. The application calls each
period a **grant** and checks it separately. If a member has an expired stamp card and a current
membership, the card can be inactive while the membership is still active.

Start with the person who will train. If a guardian paid for a child's membership, check the child's
access. The guardian's own membership has no effect on whether the child's grant is active.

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

## Examples at 18:00

A member’s stamp card expires at 18:00 with two visits left. Their membership starts at the same
instant. At **17:59** the card is still active. At **18:00** only the membership is active.

```mermaid
gantt
    accTitle: Training access from 17:00 to 19:00
    accDescr: At 18:00 the stamp card expires and the membership starts. There is no gap or overlap in access.
    dateFormat YYYY-MM-DD HH:mm
    axisFormat %H:%M
    tickInterval 30minute
    todayMarker off

    Stamp card active   :card, 2026-06-01 17:00, 2026-06-01 18:00
    Access check        :milestone, check, 2026-06-01 18:00, 0m
    Membership active   :membership, 2026-06-01 18:00, 2026-06-01 19:00
```

The chart shows only the hour on either side of the change. The card was already active at 17:00
and the membership continues after 19:00.

Here’s how the same check applies to individual grants:

| What the member has | Status at 18:00 | Why |
| --- | --- | --- |
| A membership that starts tomorrow | Inactive | The start time is still ahead. |
| A membership that starts today at 18:00 with no visit limit | Active | Access starts immediately. |
| A stamp card valid all day with one visit left | Active | One visit is enough. |
| A stamp card that ends today at 18:00 with two visits left | Inactive | Unused visits do not extend the expiry time. |
| A stamp card with no expiry date and zero visits left | Inactive | The member has used every visit. |

## Does active access mean the member has classes left this week?

No. This check only looks at the access period and remaining visits. It does not count classes
attended this week or check a weekly allowance. For example, an active membership that allows two
classes per week can still appear active after the member has attended twice.

For the underlying records and exact conditions, see the [training access data model][access-model].

[access-model]: ../logic/data-model/access.md
