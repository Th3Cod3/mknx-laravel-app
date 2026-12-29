# Legacy WordPress site — discovery brief

## What is known

- Subscriptions currently run through a live WordPress site. The [Mollie Forms reference][mollie-forms] describes
  recurring-payment behavior observed in locally installed Mollie Forms 2.7.13 source, **not** what is configured or
  active in production.
- A previous description in this repository characterized a WordPress/WooCommerce BJJ membership plugin with
  memberships, day tickets, user metadata (belt rank, status, expiry, ticket balance, attendance), and product metadata
  (subscription duration or ticket count). These are **legacy documentation claims**, not a verified inventory of the
  running site, its data, or features to copy into Laravel.
- The target [product specification][product-specification] calls the prepaid visit product a _class card_. Do not
  assume it matches a legacy _day ticket_, or that a WordPress subscription maps directly to a proposed access plan,
  without inspecting the configured products and rules.

## Audit the running site before designing migration

Record the actual WordPress/plugins versions and enabled extensions (WooCommerce, subscriptions extensions, Mollie
Forms, any custom membership plugin). Verify which system owns checkout, recurring billing, products, access status, and
check-ins. The presence of WooCommerce in older documentation does not establish that it handles current Mollie Forms
payments.

For each live subscription or relevant product, establish:

1. The form/product and price option, interval, amount/currency, renewal terms, status, and next billing date in
   WordPress **and** Mollie.
2. Whether and how a WordPress user is linked to a Mollie customer/subscription. Mollie Forms source does not store a
   WordPress user ID in its registration or subscription records; email or name alone is not a reliable automatic match.
3. Whether legacy membership access, day tickets, and attendance exist, and which records are authoritative. Do not
   treat the absence of those records in the new Laravel project as proof that WordPress has none.
4. Who can cancel or amend an existing subscription, which webhooks handle renewals, and how failed, refunded, or
   disputed payments affect access.

Keep identifiers and member data out of these docs. Record aggregate counts, field mappings, evidence, and unresolved
cases in a restricted migration worksheet. Do not copy live credentials or personal details into this repository.

## Transition boundary

Until ownership is explicitly changed, WordPress/Mollie Forms remains responsible for its existing billing flow. Laravel
may show access for linked legacy subscriptions only after a verified member match and a defined reconciliation process.
The [implementation plan][implementation-plan] describes how to validate a cutover without losing renewals or
charging twice.

[mollie-forms]: mollie-forms.md
[product-specification]: ../product-specification.md
[implementation-plan]: ../implementation-plan.md
