# Form Request authorization

Authentication establishes the actor. Check the operation and the target separately.

`StorePlanRequest` is shared by create and update. Its `authorize()` allows either permission, so
`PlanController::store` must still check `plan.create` and `PlanController::update` must check `plan.update`.
A user with one permission must never inherit the other through a shared request.

For a protected endpoint with a bound model:

1. Verify route middleware and binding. Read the bound model with `$this->route('plan')` when the route uses
   `{plan}`. For nested resources, scope the binding to the parent or verify ownership before exposing the child.
2. Use the appropriate policy or permission check for the specific action. A valid UUID alone grants no access.
3. Keep input rules and [parsing](../rules/form-requests.md) together. Use the trusted route model for
   uniqueness exceptions. Never pass a request-supplied ID directly into `Rule::unique()->ignore()`.
4. Test missing targets, forbidden actions and allowed actions separately. Follow the
   [HTTP status conventions](../rules/http-status-codes.md).
