# Testing Guidelines

## Controller Feature Tests

- Place endpoint tests in `tests/Feature/Http/Controllers/{Domain}/{ControllerName}/{Endpoint}Test.php`.
- Place authorization tests in `tests/Feature/Http/Controllers/{Domain}/{ControllerName}/{Endpoint}PermissionsTest.php`.

## Permission Tests

For each protected endpoint, test both outcomes:

- **Allowed:** a user with the required permission can access the endpoint.
- **Denied:** a user without the required permission receives `403`.

Assert the HTTP response from the endpoint, not just the result of a policy method.

## Command Execution

Run project commands through Docker Compose `web`:

```bash
docker compose exec web php artisan test
```

## Browser Tests

Browser tests live in `tests/Browser` and use Pest's `visit()` API. Keep feature and unit tests in the existing PHPUnit
class style. Browser tests run separately from the default PHPUnit suites:

```bash
docker compose build web
docker compose up -d web
docker compose exec web pnpm install
docker compose exec web pnpm run build
docker compose exec web composer test:browser
```

The `web` image includes PHP's `sockets` extension and Chromium with its Linux dependencies. Playwright is pinned in
both `package.json` and `.docker/web.Dockerfile`; update them together. Browser tests use the built assets even if a
stale `public/hot` file exists, so rebuild assets after changing Vue or CSS. Screenshots and traces from failed tests are
ignored by Git. For one test file, run `docker compose exec web php artisan test tests/Browser/MembershipTest.php`.
