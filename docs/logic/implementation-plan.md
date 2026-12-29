# MKNX implementation and billing transition plan

This is an ordered plan for the [product specification][product-specification]. The
[WordPress discovery brief][wordpress] and [Mollie Forms source reference][mollie-forms] describe
different levels of evidence. No live production inventory or member matching has been performed; milestones below are
contingent on the audit.

## 0. Audit the live system and decide billing ownership

**Do first; it gates migration and checkout work.** With authorized access, inventory active WordPress plugins,
configured Mollie Forms forms/price options, WooCommerce products (if used), and the source of any membership or
attendance data. Reconcile aggregate counts and statuses of WordPress registrations and Mollie customers, subscriptions,
and payments. Confirm renewal schedules and which provider IDs represent payments versus orders. Keep a restricted
worksheet for member-level evidence, including unmatched and duplicate cases; do not commit personal data or
credentials.

Decide and record:

- Which existing subscription is associated with which person, how the match was verified, and who reviews ambiguous
  matches. Do not match automatically on name/email alone.
- Which system owns **each existing subscription's** future charges, renewal webhooks, cancellation, and refunds during
  coexistence. Select an explicit strategy for new purchases and a separately approved strategy for any future transfer
  of existing billing. Do not create a second subscription merely to import access.
- Whether WordPress has access balances, day tickets, class, or attendance records to migrate, and how they correspond
  (or do not correspond) to the proposed Laravel products.
- What happens to access on failed/retried payments, cancellation, refund, expired cards, and grace periods; what
  history members may see. Confirm timezone and start of the weekly allowance period.

**Done when:** a versioned decision record lists the owner and provider IDs of each billing stream, approved
member-matching rules, counts of unresolved cases, confirmed source-of-truth fields, and a rollback contact/process. Do
not move live billing before this gate.

## 1. Define contracts and implement the gym core

Translate the audited rules into Laravel domain concepts, migrations, policies, services, and API responses. The initial
candidates are: member profile; class and recurring class slot; plan; purchase/payment reference; time-bounded
subscription entitlement; class-card purchase and remaining visits per card; attendance at a specific slot/date; and
staff adjustment history. These are design candidates, **not** a schema copied from Mollie Forms.

- Identify each payment and renewal by its provider, resource type, and stable provider ID. An order ID is not
  interchangeable with a payment ID. Retain references to the originating registration and subscription where available;
  make payment processing idempotent.
- Derive usable access from confirmed entitlements and recorded adjustments. Define how subscription coverage and weekly
  caps take precedence over the soonest-expiring class card. Enforce unique attendance per member and session, with
  reversible class-card consumption on staff correction.
- Implement staff permission checks at endpoint boundaries and member-only access to personal data; test the granted and
  denied cases.

**Done when:** focused tests cover plan eligibility, boundary dates, payment replay, overlapping entitlements, weekly
allowance, concurrent/double check-in, earliest-expiring card use, and restoring a visit after a correction.

## 2. Deliver timetable and membership workflows

Build staff class/slot management and a public weekly timetable, then member registration, a member dashboard, staff
member review/adjustment, check-in, and attendance search/correction. Use the confirmed payment flow for **new**
purchases; do not assume checkout or renewal is implemented just because package dependencies are installed.

**Done when:** visitors can see available classes; eligible members can see their access and check in; staff can correct
attendance and access with a visible history; the checkout flow grants access only on a confirmed paid event.

## 3. Reconcile existing subscriptions alongside WordPress

If the audit confirms legacy subscriptions should appear in Laravel, import _references and verified access_ through a
repeatable reconciliation process. Compare provider status with local Mollie Forms records (which may be stale). Resolve
disputed matches manually. Run a dry-run with counts and exceptions before any access is published. Keep
WordPress/Mollie Forms responsible for legacy charging until a separate billing ownership change is explicitly approved.

Define a reliable way for Laravel access to follow paid renewals (for example, a verified feed and periodic
reconciliation), including missed notifications and reversals. Only the designated owner processes a renewal for access;
replays must not extend access twice. Never publish access for an unresolved account match.

**Done when:** sampled subscription timelines agree with Mollie, exceptions are reviewed, repeated imports do not
duplicate access, and legacy members keep access through a real renewal cycle without a second charge.

## 4. Release and monitor

Trial the new experience with staff and a limited member cohort. Monitor failed/duplicate event handling, access
mismatches, unmatched accounts, renewal gaps, and attendance corrections. Keep a documented route back to the legacy
billing flow while it owns existing subscriptions. Only retire or transfer that flow after renewals, cancellations,
refunds, member communications, data retention, and reconciliation have been validated and separately approved.

**Release gate:** every active billing stream has a single charge owner, a defined access update path, reviewed
exceptions, and a tested recovery procedure. Unresolved migration cases remain visible to staff rather than being
silently assigned to members.

[product-specification]: product-specification.md
[wordpress]: legacy/wordpress.md
[mollie-forms]: legacy/mollie-forms.md
