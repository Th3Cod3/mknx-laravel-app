# MKNX Gym Management — Product Specification

## Purpose

MKNX is an application for managing a Brazilian Jiu-Jitsu gym. Members can purchase access, see the class timetable,
track their membership or class credits, and record visits. Staff can manage classes and members and review attendance.

This specification describes the intended Laravel product, not the behavior of the live WordPress site. The new Laravel
project has no member access, class, or attendance records to carry over internally; whether those records exist in
WordPress remains to be audited. Existing recurring billing runs through WordPress and Mollie Forms; see the
[legacy site brief][wordpress], [Mollie Forms reference][mollie-forms], and
[implementation plan][implementation-plan].

## People and access

- **Visitors** can browse the public class timetable and learn about the available membership options.
- **Members** can sign in, view their access and class history, and record attendance at eligible classes.
- **Staff** can manage the timetable, review and correct member access, and search attendance records.

## Membership options

### Subscriptions

- A subscription grants access for a defined number of days.
- Plans allow one class per week, two classes per week, or unlimited classes per week.
- Buying another subscription extends an existing unexpired subscription; otherwise, access begins with the new
  purchase.
- Members can see whether their subscription is active, when it expires, and how many classes per week it allows.
- The product should support both fixed-duration purchases and recurring memberships. Access for recurring memberships
  depends on confirmed paid billing periods; the exact renewal, grace-period, and cancellation rules still need a
  decision.

### Class cards

- A class card grants a fixed number of visits and has an expiry date.
- Buying another card adds visits to the member's available balance. Each card keeps its own expiry date; visits from
  the card expiring soonest are used first.
- Members can see their remaining visits and expiry date.
- If a member has both a subscription and a class card, their subscription is used first. A class-card visit is used
  when their weekly subscription allowance has been reached.

### Purchases and adjustments

- Once a purchase is confirmed as paid, the member receives the access included in it.
- The same confirmed payment or renewal must not grant access twice if its notification is retried.
- Staff can review and adjust a member's subscription and class-card access when necessary.
- The application should show a history of purchases and access adjustments so staff and members can understand changes
  to their balances.

## Classes and timetable

- Staff can create and update classes with a name, description, optional image, and one or more recurring weekly meeting
  times.
- A class can meet on multiple days, or more than once on a day.
- Visitors and members can view a weekly timetable grouped by day and ordered by start time.
- A member's dashboard highlights classes taking place today.
- Classes no longer offered should not appear on the public timetable.

## Attendance

- A signed-in member can record attendance for a class when they have valid subscription access or at least one valid
  class-card visit.
- Each recorded visit shows the class, date, and whether it was covered by a subscription or class card.
- The same visit cannot be recorded twice. The member can see recent attendance and their weekly usage.
- When a class-card visit is used, the available visit count decreases by one.
- If the member has reached their subscription's weekly limit and has no valid class-card visits left, the application
  explains why they cannot record another visit.
- Staff can view attendance across members and filter it by class, date, or member. Staff can correct or remove an
  incorrect record.

## Member dashboard

The dashboard should bring together:

1. Current subscription status, expiry, and weekly allowance.
2. Available class-card visits and expiry.
3. Today's classes and their attendance status.
4. Recent attendance, including how each visit was covered.
5. A link to the full class timetable.

Members may have a personal identification code; whether it will be displayed as a scannable barcode is a separate
product decision.

## Staff experience

- Manage classes and their weekly meeting times.
- View members and update their access when needed.
- See a member's attendance history.
- Search attendance records by class, member, and date.
- Correct mistaken attendance entries while retaining a clear record of the correction.

## Agreed product behavior

- Support fixed-duration and recurring subscriptions; protect existing Mollie Forms billing during transition.
- New members complete sign-up before checkout; existing members can renew or buy another class card.
- Both staff check-in and optional member self-check-in are supported. Members may check in after a class ends.
- A member may attend two sessions of the same class on the same day; no daily limit has been agreed.
- Removing a class-card-funded attendance record restores its visit. Use visits from the soonest-expiring card first.

## Decisions still needed

- Identify the live WordPress products/forms and decide whether existing day tickets, access, or attendance data must
  migrate; the old plugin description is not evidence of live records.
- Decide how existing Mollie customers/subscriptions are verified and linked to Laravel members, including unmatched and
  duplicate cases.
- Decide whether legacy subscriptions continue to be billed by Mollie Forms alongside new Laravel checkout, and when (if
  ever) billing ownership changes.
- Define failed-payment, grace-period, cancellation, refund, and mid-period plan-change effects on access; set the
  weekly allowance reset day and timezone.
- Confirm how a staff-adjusted balance or visit correction is audited and whether the member's identification code needs
  a barcode.

## Existing billing continuity

- The Laravel project itself has no legacy gym records; live WordPress data has not been inventoried.
- Mollie Forms handles existing recurring arrangements. Before replacing any part of that flow, verify active
  subscriptions and preserve renewals without charging members twice or interrupting payments.
- Mollie Forms registrations are not automatically member accounts. Link legacy payments to Laravel members only through
  a verified matching process, with unresolved matches held for staff review. What billing history should appear to
  members is still to be decided.

## First-release outcome

A successful first release lets staff publish a timetable and manage membership options, lets members purchase access
and see it on their dashboard, and lets eligible members record class attendance. Staff can find and correct attendance
records. Existing Mollie subscriptions continue safely in their documented billing flow, and linked legacy access is
shown only after reconciliation; no member is charged twice for the transition.

[wordpress]: legacy/wordpress.md
[mollie-forms]: legacy/mollie-forms.md
[implementation-plan]: implementation-plan.md
