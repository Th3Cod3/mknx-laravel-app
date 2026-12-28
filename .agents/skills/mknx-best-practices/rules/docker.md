# Docker and project commands

Run project commands from the active checkout through Docker Compose. Use the `web` service for PHP, Artisan,
Composer, pnpm and frontend tools. Run Git on the host. A command shown without a Compose prefix in another
guide is the command to run inside `web`. For automation, use `exec -T` to disable the interactive terminal.

## Services

Check `docker compose ps` before starting services. Start only what the task needs:

```bash
docker compose up -d web
```

`web` depends on `db`. For a database-only task such as inspecting a local export, use `docker compose up -d db`.
Start the optional database UI with `docker compose up -d phpmyadmin` only in a private environment.
Run host scripts that invoke Compose themselves from the host. Leave existing services running and preserve volumes.

## Development and verification

Examples for a focused test, static analysis and IDE metadata generation:

```bash
docker compose exec -T web php artisan test --compact --no-interaction tests/Feature/Http/Controllers/Memberships/PlanController/IndexTest.php
docker compose exec -T web composer types:check
docker compose exec -T web composer ide
```

Follow the [testing rules](testing.md) for database isolation. Generate metadata only against a schema matching
the checkout. The project directory is mounted into `web`, so formatters and generators can modify host files.

## Database setup

Confirm the target database and authorization before applying migrations or seeders. For a fresh local database:

```bash
docker compose exec -T web php artisan migrate --no-interaction
docker compose exec -T web php artisan db:seed --class=PermissionsSeeder --no-interaction
```

After permission changes, check `docker compose exec -T web php artisan list --raw --no-interaction` for
`user:update-permissions`. If available, run `docker compose exec -T web php artisan user:update-permissions --no-interaction`.
If absent, report the missing command. `PermissionsSeeder` can delete permissions and resync the admin role;
review its effects before running it on an existing database. Never reset a shared database to run tests.

## Browser tests

When browser verification is requested, check that `tests/Browser` contains the target tests and that `web`
uses the image built from `.docker/web.Dockerfile`. The base image may lack Chromium or PHP sockets. Check
the Compose build configuration before rebuilding. Keep Playwright versions aligned in `package.json` and
`.docker/web.Dockerfile`.

For browser verification that needs fresh assets, build them before running the browser suite:

```bash
docker compose exec -T web pnpm run build
docker compose exec -T web composer test:browser
```

Skip frontend builds for ordinary backend tests and documentation changes.
