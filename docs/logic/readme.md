# MKNX product and migration documentation

MKNX is moving gym membership management into a Laravel application while recurring payments currently run through
WordPress and Mollie Forms. These documents distinguish observed legacy behavior, the intended product, and work that
still needs validation.

| Document                                                   | What it covers                                                                                           |
| ---------------------------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| [Product specification](product-specification.md)          | Intended member, staff, class, access, and attendance experience.                                        |
| [WordPress legacy context](legacy/wordpress.md)            | Earlier plugin description and what remains unverified on the live site.                                 |
| [Mollie Forms technical reference](legacy/mollie-forms.md) | Source-reviewed plugin storage and recurring-payment flow; **not** a production audit or Laravel schema. |
| [Implementation plan](implementation-plan.md)              | Discovery, billing continuity, milestones, and release gates.                                            |

Start with the legacy audit before deciding how to link existing subscriptions to members or replacing the checkout
flow. The untracked programming patterns under `docs/programming/patterns/` are separate draft guidance and are not
product requirements.
