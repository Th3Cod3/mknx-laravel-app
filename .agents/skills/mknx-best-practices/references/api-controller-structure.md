# Controller responsibilities

Follow the [plan editor](repository-layout.md) from route to page. `PlanController::index` checks `plan.list`,
returns `memberships/Plans` through Inertia and supplies a `PlanResource` collection plus enum choices.
The page reads `plans.data`; changing the wrapper affects the table even when row fields stay the same.

- Check [authorization](form-request-authorization.md) before exposing data. Scope queries to records the actor
  may access before filtering, counting or paginating. Allowlist sortable columns if sorting is supported.
- Keep validation in the request and expose only the intended [resource fields](../rules/json-resources.md).
  Load the relationships those fields need. `refresh()` can reload already loaded relationships.
- Preserve the endpoint's response contract. The plan editor submits a form and receives a redirect with feedback.
  A JSON endpoint can return a resource or paginated collection. Check the caller before changing either response.
- Use a transaction for related database writes. External calls cannot be rolled back by the database; design
  retry and reconciliation behavior separately. Extract shared operations when multiple entry points need them.
