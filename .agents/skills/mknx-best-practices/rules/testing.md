# Testing Guidelines

## Controller Feature Tests

- Place endpoint tests in `tests/Feature/Http/Controllers/{Domain}/{ControllerName}/{Endpoint}Test.php`.
- Place authorization tests in `tests/Feature/Http/Controllers/{Domain}/{ControllerName}/{Endpoint}PermissionsTest.php`.

## Permission Tests

For each protected endpoint, cover the applicable boundaries:

- **Allowed:** a user with the required permission can access the endpoint.
- **Denied:** use `assertForbidden()` for an authenticated user denied a visible action.
- **Out of scope:** verify a permitted user cannot manage an unrelated record. When the endpoint conceals
  that record, use `assertNotFound()` and compare with a missing record. Otherwise assert the documented denial.

Follow the [HTTP status rules](http-status-codes.md). Assert the exact endpoint response; accepting either
`403` or `404` can hide a disclosure regression. For denied writes, verify the record remains unchanged.

## Test execution

Use Pest for new tests. Preserve existing PHPUnit tests when changing coverage. Verify the test connection points
at a disposable database before running database tests, especially when using refresh or truncation traits.
Run the narrowest relevant test path or filter. See [project commands](docker.md#development-and-verification).

## Browser Tests

Browser tests use Pest's `visit()` API and run separately from the default PHPUnit suites.
See [browser test setup and commands](docker.md#browser-tests).
