# Server-side tables

Use `VDataTableServer` when the server owns pagination. A table that receives the full collection, such as
the plan editor's `PlanTable`, can keep local pagination.

For a Laravel paginated resource, map the server response to Vuetify:

| Vuetify prop | Source |
| --- | --- |
| `items` | Current page's `data` |
| `items-length` | `meta.total` across all matching pages |
| `page` | `meta.current_page` |
| `items-per-page` | `meta.per_page` |
| `loading` | Request state owned by the page or composable |

Keep the response envelope separate from the generated row type. Use the stable row `id` as `item-value`.
Disable sorting for unsupported columns. Forward pagination changes to one request handler, preserving applied
filters and resetting to page one when the user submits a new search. Avoid binding two events that fetch the same page.

Validate page sizes and filter values on the server. Check that the total respects authorization scope.
Test an empty result, the last page, a filter change, and recovery after a failed request.
