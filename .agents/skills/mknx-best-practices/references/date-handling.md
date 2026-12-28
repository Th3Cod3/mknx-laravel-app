# Dates and timestamps

Decide whether a value represents a calendar day or an instant before formatting it.

- Keep a date-only value such as `2026-03-01` as a validated `YYYY-MM-DD` string for a date input. Parsing that
  string with `new Date()` interprets it as UTC midnight, which can display as the previous day west of UTC.
- Send instants with an explicit offset or `Z`. Choose the display timezone deliberately. A `datetime-local`
  input carries no offset; agree on the timezone at the request boundary before converting it to an instant.
- Keep empty optional dates empty. Reuse an existing formatter if it handles the same kind of value. Put shared
  formatting under `resources/js/lib/formatters/` following the [Vue conventions](../rules/vue.md).

For regression coverage, check the same calendar day on both sides of UTC and include a daylight-saving transition
when local times influence the result.
