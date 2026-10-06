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
