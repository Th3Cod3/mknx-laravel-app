# HTTP status codes

- Import `Illuminate\Http\Response` and use named status constants in `abort()`, `abort_if()`, `abort_unless()`, and explicit response statuses.
- When a controller also returns an Inertia page, import `Inertia\Response as InertiaResponse` and use
  `InertiaResponse` for the page's return type. Keep `Illuminate\Http\Response` unaliased.
- For an authenticated user denied access to a visible resource, return `403`. Return `404` for a missing
  resource or when the endpoint deliberately conceals its existence, including a child outside a scoped binding.
  Preserve the endpoint's disclosure policy.
- In tests, prefer named assertions such as `assertForbidden()` and `assertNotFound()`. If there is no named assertion, pass a `Response::HTTP_*` constant to `assertStatus()`.

Example imports for a controller whose `index()` method returns `InertiaResponse`:

```php
use Illuminate\Http\Response;
use Inertia\Response as InertiaResponse;
```

Inside the method, check permission before loading the page data:

```php
abort_unless(requiredAuthUser()->can('plan.list'), Response::HTTP_FORBIDDEN);
```
