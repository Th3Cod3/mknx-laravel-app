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
docker compose exec -T web vendor/bin/pest --compact tests/Feature/Http/Controllers/Memberships/PlanController/IndexTest.php
docker compose exec -T web composer types:check
docker compose exec -T web composer ide
```

Follow the [testing rules](testing.md) for database isolation. Generate metadata only against a schema matching
the checkout. The project directory is mounted into `web`, so formatters and generators can modify host files.

Keep local test settings in the ignored `.env.testing`. `setup_worktree.sh` creates it with in-memory SQLite
and array cache and sessions. Avoid setting test drivers in Compose: container variables take precedence
over Laravel's environment files. For an older container that still exports file drivers, run tests with
`docker compose exec -T web env -u CACHE_STORE -u SESSION_DRIVER vendor/bin/pest --compact` and the test path.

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

Check that `tests/Browser` contains the target tests. The shared `th3cod3/php-laravel:latest` image built
in RSI supplies PHP sockets and Chromium. Keep `package.json` and `pnpm-lock.yaml` aligned with the exact
Playwright version used to install Chromium in that image. After an image change, verify the running service:

```bash
docker compose exec -T web php -r 'exit(extension_loaded("sockets") ? 0 : 1);'
docker compose exec -T web pnpm exec playwright --version
docker compose exec -T web node -e 'require("playwright").chromium.launch().then(browser => browser.close())'
```

For browser verification that needs fresh assets, build them before running the browser suite:

```bash
docker compose exec -T web pnpm run build
docker compose exec -T web composer test:browser
```

Skip frontend builds for ordinary backend tests and documentation changes.
