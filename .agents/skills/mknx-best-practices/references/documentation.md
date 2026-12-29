# Worked documentation examples

[Documentation rules][rules] · [Technical index][index]

## Explain a decision to a member

The [training access guide][guide] uses different illustrations for three common questions:

| Reader’s question | Example | Illustration |
| --- | --- | --- |
| Why is my card inactive when I have two visits left? | The card expired at 18:00. Unused visits do not extend it. | Follow the expiry branch in the decision chart. |
| Which grant is active at 18:00? | At 17:59 the card is active. At 18:00 the membership takes over. | The bars meet at the access check milestone. |
| What if my card has no expiry but zero visits? | The balance is exhausted. | The examples table shows the outcome without inventing an expiry time. |

The timeline uses a fixed date, clock labels, and `todayMarker off` so the result stays the same
whenever someone opens the guide. The visible two-hour window is shorter than either grant.
The accompanying text explains what continues beyond the chart.

## Trace a purchase through the data model

The [access reference][access] starts with the grant. Its diagram highlights the grant and adjustment
tables and includes the payment fields needed to identify the charge. The lookup table then follows
a guardian’s purchase to the child’s card and a staff correction.

For a recurring membership, the [people reference][people] starts with the child and asks which
guardian paid. The [billing reference][billing] starts with a renewal and follows the subscription
back to the child’s purchase. The [domain index][domains] helps readers choose a starting point.

[rules]: ../rules/documentation.md
[index]: ../../../references/README.md
[guide]: ../../../../docs/features/training-access.md
[access]: ../../../../docs/logic/data-model/access.md
[people]: ../../../../docs/logic/data-model/people.md
[billing]: ../../../../docs/logic/data-model/billing.md
[domains]: ../../../../docs/logic/data-model/readme.md
