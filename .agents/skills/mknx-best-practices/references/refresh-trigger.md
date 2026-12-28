# Refreshing page data

First identify who owns the data. For an Inertia page backed by a controller, keep the server props authoritative.
For example, `memberships/Plans.vue` passes `plans.data` to `PlanTable` and owns the selected plan and modal state.
After a successful form redirect, use the returned props. An additional fetch can duplicate the request.

For a [server table](v-data-table-server.md), send pagination and filter changes to the owner. Refresh only
the affected props when the remaining page data is still valid. Reapply the last submitted filters.

If a child fetches its own data and a sibling changes it, a parent-owned counter is one possible design:
increment a `ref(0)` in the parent after success, pass its value as a prop, and watch that prop in the child.
Use a single initial load and avoid remounting the component to trigger a fetch. Keep this optional pattern
for cases where a shared owner cannot refresh the data directly.
