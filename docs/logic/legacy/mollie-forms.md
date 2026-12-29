# Mollie Forms — current billing technical reference

Companion to the [product specification][product-specification] and [WordPress discovery brief][wordpress].
This file documents the **Mollie Forms integration currently used for payments**. The ERD shows Mollie Forms storage and
logical links visible in source code; it is not a proposed Laravel schema.

Source reviewed: locally installed Mollie Forms version `2.7.13`. It is installed under
`wp-content/plugins/mollie-forms/` but ignored by Git. No production database, configured forms, Mollie account, or live
subscriptions were inspected.

## Billing data ownership

| Component    | Current responsibility                                                                                    | Data location                                                    |
| ------------ | --------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------- |
| Mollie Forms | Registration forms, selected price options, customer/payment records and recurring subscription creation. | `mollie_forms_*` tables plus WordPress form posts/post metadata. |
| Mollie       | Actual payment, customer and subscription resources.                                                      | External provider IDs are stored in Mollie Forms records.        |

The installed Mollie Forms code does not persist a WordPress user ID in a registration or subscription. Its records
identify customers with Mollie customer IDs, form submissions, and submitted name/email fields. Nothing reviewed here
establishes a link between a form submission and an application member account.

## Mollie Forms storage ERD

The diagram covers the plugin's **custom tables and observed logical associations**, not database-enforced foreign keys.
`post_id` points to the relevant `mollie-forms` form post; standard WordPress tables are omitted. Column lists are
selective and preserve names used by the installed plugin.

```mermaid
erDiagram
    MF_PRICE_OPTIONS {
        int id PK
        int post_id
        string description
        decimal price
        string frequency
        string frequency_value
        int times
    }
    MF_CUSTOMERS {
        int id PK
        int post_id
        string customer_id
        string name
        string email
    }
    MF_REGISTRATIONS {
        int id PK
        int post_id
        string customer_id
        string subscription_id
        decimal total_price
        string currency
        datetime created_at
        int subs_fix
    }
    MF_REGISTRATION_FIELDS {
        int registration_id
        string type
        string field
        string value
    }
    MF_REGISTRATION_PRICE_OPTIONS {
        int id PK
        int registration_id
        int price_option_id
        int quantity
        decimal price
        string frequency
    }
    MF_PAYMENTS {
        int id PK
        int registration_id
        string payment_id
        string payment_status
        string payment_mode
        decimal amount
        string rfmp_id
    }
    MF_SUBSCRIPTIONS {
        int id PK
        int registration_id
        string customer_id
        string subscription_id
        string sub_interval
        string sub_status
    }

    MF_CUSTOMERS ||--o{ MF_REGISTRATIONS : same_provider_customer_id
    MF_REGISTRATIONS ||--o{ MF_REGISTRATION_FIELDS : has
    MF_REGISTRATIONS ||--o{ MF_REGISTRATION_PRICE_OPTIONS : contains
    MF_PRICE_OPTIONS |o--o{ MF_REGISTRATION_PRICE_OPTIONS : selected_as
    MF_REGISTRATIONS ||--o{ MF_PAYMENTS : has
    MF_REGISTRATIONS ||--o{ MF_SUBSCRIPTIONS : starts
```

**Relationship notes:**

- `MF_*` denotes a table named `{$wpdb->prefix}mollie_forms_*`, not a new table. The table definitions in Mollie Forms'
  `classes/Migrator.php` declare ID keys but no foreign-key constraints for these links.
- `post_id` in price options, customers, and registrations identifies the form post, not a member.
- The customer-to-registration line uses the **Mollie string ID** (`customer_id`), not `mollie_forms_customers.id`.
  Price-option references can be absent for registration lines representing discounts, shipping, or payment costs. A
  registration may have multiple payments and recurring subscriptions.
- No member-account link to a Mollie Forms registration appears in the reviewed plugin; name or email similarity is not
  an identifier link. Mollie Forms fields and form configuration are also held in form post metadata.

## Mollie Forms records and sequence

The installed Mollie Forms version defines these local tables (with the WordPress prefix): `mollie_forms_registrations`,
`mollie_forms_registration_fields`, `mollie_forms_registration_price_options`, `mollie_forms_price_options`,
`mollie_forms_customers`, `mollie_forms_payments`, `mollie_forms_subscriptions`, and `mollie_forms_discount_codes`. Form
settings (including field layout, payment API type, currency, and API key) are saved as form post metadata. The plugin's
`Migrator.php` also contains paths for older `rfmp_*` tables and a legacy subscription storage mode.

1. A form is displayed with the selected `mollie-forms` post ID. Its field definitions are read from `_rfmp_fields_*`
   post metadata and its selectable prices from `mollie_forms_price_options`.
2. On submission, the plugin creates a Mollie customer and a row in `mollie_forms_customers`, followed by a
   registration, submitted field rows, and selected price-option snapshot rows. Name and email are submitted fields and
   customer attributes; there is no stored WordPress user ID.
3. The form creates either a Mollie **payment** or **order**, depending on its `_rfmp_api_type` setting. The initial
   local payment row records a Mollie payment ID or order ID in `payment_id` plus the registration ID, amount, mode, and
   status. A recurring option marks the initial payment as the first in a sequence.
4. The webhook fetches the provider resource and updates local payment status. On a paid first payment, it creates a
   provider subscription for each recurring price option and records provider subscription/customer IDs, interval, and
   status locally. On later subscription payments, its `sub` path inserts or updates a local payment row associated with
   the registration, then returns before `rfmp_payment_paid` is fired.
5. The WordPress admin registration page can query Mollie to refresh subscription statuses and has a subscription
   cancellation action. The local status column is therefore not necessarily a live reflection of Mollie until
   refreshed.

The installed plugin emits `rfmp_form_submitted`, `rfmp_customer_created`, `rfmp_order_created`, `rfmp_payment_created`,
`rfmp_webhook_called`, and `rfmp_payment_paid` actions on the applicable paths. The recurring-payment `sub` path exits
before the last action.

## Known boundaries of this reference

- Production form posts, submitted field values, database row counts, and actual Mollie account state have not been
  inspected. This reference documents the installed plugin's code paths and schema declarations, not a completed
  production audit.
- The reviewed source does not reveal which configured Mollie Forms price options are used for gym subscriptions or
  which existing customers have active subscriptions.
- `mollie_forms_registrations.customer_id`, `mollie_forms_customers.customer_id`,
  `mollie_forms_subscriptions.customer_id` and `subscription_id` are provider IDs; the distinct numeric `id` fields are
  local row IDs. The Mollie Forms `payments.payment_id` can be a Mollie order ID for forms using the Orders API.
- The installed dependency is Git-ignored and may differ from the version deployed elsewhere. No implementation choices
  for a replacement application are prescribed here.

## Code references

- Installed Mollie Forms: `wp-content/plugins/mollie-forms/mollie-forms.php`, `classes/MollieForms.php`,
  `classes/Migrator.php`, `classes/Form.php`, `classes/Webhook.php`, `classes/Admin.php` (`classes/` paths relative to
  its plugin directory).

[product-specification]: ../product-specification.md
[wordpress]: wordpress.md
