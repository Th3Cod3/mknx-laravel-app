# MKNX product and migration documentation

MKNX is moving gym membership management into a Laravel application while recurring payments currently run through
WordPress and Mollie Forms. These documents distinguish observed legacy behavior, the intended product, and work that
still needs validation.

| Document                                                   | What it covers                                                                                           |
| ---------------------------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| [Product specification][product-specification]          | Intended member, staff, class, access, and attendance experience.                                        |
| [Payment verification][verification] | Check whether to retry a payment, cancel unpaid checkout or investigate missing access. |
| [First subscription payment][first-payment] | Check the first paid period and an interrupted subscription setup. |
| [Mollie checkout and webhooks][mollie] | Identify payments, check creation keys and read webhook delivery records. |
| [Payment workflow][workflow] | Follow hosted checkout, cancellation, verification, locking and recovery. |
| [Payment examples][payment-examples] | Trace seven checkout scenarios with diagrams, changes to payment and access records, and regression tests. |
| [Training access][training-access]          | How start times, expiry, and remaining visits affect a member's access.                                  |
| [Data model by domain][data-model]              | People, memberships, billing, and training access: tables, relationships, and business rules.           |
| [WordPress legacy context][wordpress]            | Earlier plugin description and what remains unverified on the live site.                                 |
| [Mollie Forms technical reference][mollie-forms] | Source-reviewed plugin storage and recurring-payment flow; **not** a production audit or Laravel schema. |
| [Implementation plan][implementation-plan]              | Discovery, billing continuity, milestones, and release gates.                                            |

Start with the legacy audit before deciding how to link existing subscriptions to members or replacing the checkout
flow. For implementation standards and examples, see the [technical index][technical-index].

[product-specification]: product-specification.md
[verification]: ../features/payment-verification.md
[first-payment]: ../features/subscriptions.md
[mollie]: ../architecture/mollie.md
[workflow]: ../architecture/payment-workflow.md
[payment-examples]: ../architecture/payment-examples.md
[training-access]: ../features/training-access.md
[data-model]: data-model/readme.md
[wordpress]: legacy/wordpress.md
[mollie-forms]: legacy/mollie-forms.md
[implementation-plan]: implementation-plan.md
[technical-index]: ../../.agents/references/README.md
