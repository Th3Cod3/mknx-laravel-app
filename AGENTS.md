# AGENTS.md

## 1) Purpose

This guide defines how coding agents should work in this repository:

- Follow project architecture and naming conventions.
- Make minimal, safe, and verifiable changes.
- Preserve domain behavior unless a bug is identified.

---

## 2) Instruction Priority

When instructions conflict, use this order:

1. System/runtime instructions
2. Developer/tooling instructions
3. `AGENTS.md`
4. User request details and style preferences

If a conflict is still unclear, state it explicitly and use the safest non-destructive default.

---

## 3) Project Overview

- **Backend**: Laravel 13 (PHP 8.5) — APIs, Jobs/Queues, Policies, Resources.
- **Frontend**: Vue 3, TypeScript, Inertia 3 and Vuetify 4.

## 4) Project guidance

- Before planning or editing, read the [path map](.ai/rules/index.md) and matching rules. Search
  `.agents/skills/mknx-best-practices/rules/` for additional guidance on the affected behavior.
- For implementation and review, use [MKNX best practices](.agents/skills/mknx-best-practices/SKILL.md)
  alongside relevant framework skills.
- For staging, reviewing a proposed commit or acting on approval, use
  [staged commit review](.agents/skills/staged-commit-review/SKILL.md).
- Before running project commands, follow the [Docker rules](.agents/skills/mknx-best-practices/rules/docker.md).

### Laravel Boost maintenance

- If `search-docs` is unavailable, report it and consult the installed package source or official
  documentation for the installed version.
- Run `boost:install`, `boost:update` or convention inference only on explicit request. They can rewrite
  project guidance and client settings. Regenerate in an isolated copy with PHP and frontend dependencies
  installed, then review the diff before applying changes.
- Preserve the project skills, the path map and the three MCP client configurations. Keep `.ai/rules/`
  limited to the index and check that generated instructions still point to the rules above.

---

## 5) Agent Workflow

### 5.1 Before changing code

1. Read `AGENTS.md`.
2. Identify impacted domain(s).
3. Read only relevant files/routes for the requested change.
4. State a short plan (files to edit, why).

### 5.2 Small-task exception

For trivial/single-file edits, skip deep exploration and apply the smallest safe change.

### 5.3 During edits

- Respect existing flow: Requests -> Controllers -> Services/Actions -> Models -> Resources.
- Keep validation in Form Requests.
- Keep serialization in Resources.
- Add/update Policies for auth-sensitive changes.
- Avoid unrelated refactors.

### 5.4 After edits

- Run focused verification first (file-level tests/static analysis when possible).
- Format PHP with Pint using `composer format`.
- Format JS/Vue with vp using `pnpm check:fix`.
- Do not run frontend builds by default; only run them when explicitly requested or when a build-specific issue must be
  verified.
- Report changed files and verification result.
- Do not make destructive git changes unless explicitly requested.

---

## 6) Static Analysis & Typing Rules (PHPStan/Larastan)

### 6.1 Builder typing

- Prefer `Illuminate\Database\Eloquent\Builder` when generic typing is needed.
- Use method-level generic docs where useful:
  - `@param Builder<Model>|null $query`
  - `@return Builder<Model>`

### 6.2 Relationship callback typing

- When `whereHas`/`whereHasMorph` inference fails, type only the **inner relation scope**:

```php
function (Builder $q) {
    /** @var Builder<RelatedModel> $q */
    return $q->where('column', $value);
}
```

- Prefer this scoped fix over broad refactors.
- Do not add raw SQL only to silence type errors unless explicitly approved.

### 6.3 Bug vs typing issue

If typing does not resolve an error:

1. Check for real column/name/cast bugs first.
2. If unresolved, check model property typing/casts/docs.
3. If still unresolved, stop and ask before broad changes.
4. Prevent using `@phpstan-ignore-line`, `@phpstan-ignore-next-line` or `@var` to silence errors unless explicitly
   approved.

---

## 7) Permissions & Policies

Permissions are defined in `/config/permissions.php` and grouped by domain.

Examples:

- `{domain|model}.{action}` (example: `vehicle.view`, `invoice.create`)
- `{domain|model}.{relationship}.{action}` (example: `vehicle.inspection.view`)

Common action names:

- `view`
- `create`
- `update`
- `delete`
- `list`

Policies live in `app/Models/{domain}/Policies/{ModelName}Policy.php`.

Use Laravel policy methods:

- `viewAny`
- `view`
- `create`
- `update`
- `delete`
- `restore`
- `forceDelete`

### 7.1 Permission

- After changing `/config/permissions.php`, follow the
  [permission synchronization instructions](.agents/skills/mknx-best-practices/rules/docker.md#database-setup).

---

## 8) API & Routing Conventions

- Route names: `{model|domain}.[{relationship}.]action`
- Prefer resourceful controllers;
- Return Resources (include pagination metadata where applicable).
- Keep error responses consistent JSON shape.

---

## 9) Testing Guidelines

- Follow the [testing guidelines](.agents/skills/mknx-best-practices/rules/testing.md).
- Permission tests must cover both permission grants and manageability scope constraints.

---

## 10) Security, Privacy, and Data Handling

- Do not read `.env`.
- Mask/avoid PII in logs and API resources.
- Enforce policies/guards at controller boundary.
- Do not expose admin-only fields in resources.

---

## 13) Documentation Audience Split

See [documentation ownership](.agents/skills/mknx-best-practices/rules/documentation.md) for where to maintain
project rules, examples and operational documentation.

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `pnpm run build` or ask the user to run `pnpm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Prefer Boost tools for supported tasks. Use `database-schema` to inspect table structure and
  `database-query` for read-only queries. Limit results to the fields needed and avoid personal data.
- Use `get-absolute-url` to check project URLs before sharing them. Use `browser-logs` for recent browser errors.

## Searching documentation

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, configuration or version-specific
  behavior. Reuse relevant results already in context. Skip searches for copy-only changes.
- Scope searches with `packages` when known. Use several topic queries, such as `["rate limiting", "routing"]`.
  Boost supplies package information, so omit package names from the queries.
- Words in a query match together with stemming. Quote exact phrases, such as `"infinite scroll"`, or combine
  them with keywords. Separate queries provide alternatives.

## Project Rules

- Follow [Project guidance](#4-project-guidance) before planning or editing.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Follow existing application Enum naming conventions.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== wayfinder/core rules ===

# Laravel Wayfinder

This application uses Laravel Wayfinder to generate TypeScript from its Laravel code: route and controller-action functions, form request types, model interfaces, enums, Inertia page props, broadcast channels and events, and Vite environment variables.

- Generated files live under `resources/js/wayfinder` and are imported from `@/wayfinder/...`. Never hand-edit them; change the PHP and run `php artisan wayfinder:generate`.
- Import route functions from the path matching the controller's PHP namespace (`@/wayfinder/App/Http/Controllers/PostController`), named routes from `@/wayfinder/routes/<name>`, and every type from `@/wayfinder/types`.
- Import types rather than redeclaring them. A hand-written interface for a model, page props or a form request will drift.
- Keep anything that should not reach the browser out with the `#[WayfinderIgnore]` attribute, or a `@wayfinder-ignore` comment for an array key.

When working on Wayfinder itself — generating types, wiring the Vite plugin, choosing what to leave out, or debugging missing output — invoke `wayfinder-development` for detailed rules.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

=== inertia-vue/core rules ===

# Inertia + Vue

Vue components must have a single root element.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

=== spatie/laravel-activitylog/core rules ===

# spatie/laravel-activitylog

Activity logging package for Laravel. Logs model events and manual activities to a database table.

## Key Concepts

- **Activity**: An Eloquent model (`Spatie\Activitylog\Models\Activity`) storing log entries with subject, causer, event, attribute_changes, and properties.
- **Subject**: The model being acted upon (polymorphic `subject_type`/`subject_id`).
- **Causer**: The model that caused the action, typically the authenticated user (polymorphic `causer_type`/`causer_id`).
- **LogOptions**: Fluent configuration object returned by `getActivitylogOptions()` on models using the `LogsActivity` trait.
- **ActivityEvent**: Enum with cases `Created`, `Updated`, `Deleted`, `Restored`.
- **`attribute_changes`** column: stores `{"attributes": {...}, "old": {...}}` for tracked model changes.
- **`properties`** column: stores custom user data set via `withProperties()`.

## Traits

### `LogsActivity`

Add to models to automatically log create/update/delete events. Optionally implement `getActivitylogOptions()` to configure which attributes to track (defaults to logging events without attribute changes).

```php
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Article extends Model
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
```

### `CausesActivity`

Add to user/causer models. Provides `activitiesAsCauser()` relationship.

### `HasActivity`

Combines `LogsActivity` and `CausesActivity`. Provides `activities()`, `activitiesAsSubject()`, and `activitiesAsCauser()`.

## Manual Logging

```php
activity()
    ->performedOn($article)
    ->causedBy($user)
    ->event(ActivityEvent::Updated)
    ->withProperties(['key' => 'value'])
    ->log('Article was updated');
```

## LogOptions Methods

| Method | Description |
|--------|-------------|
| `logFillable()` | Log all fillable attributes |
| `logAll()` | Log all attributes |
| `logOnly(array)` | Log specific attributes |
| `logExcept(array)` | Exclude attributes |
| `logOnlyDirty()` | Only log changed attributes |
| `dontLogEmptyChanges()` | Skip logging when no tracked attributes changed |
| `dontLogIfAttributesChangedOnly(array)` | Ignore updates that only change these attributes |
| `useLogName(string)` | Set custom log name |
| `setDescriptionForEvent(Closure)` | Custom description per event |
| `useAttributeRawValues(array)` | Store raw (uncast) values |

## Querying Activities

```php
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Enums\ActivityEvent;

Activity::forEvent(ActivityEvent::Created)->get();
Activity::causedBy($user)->get();
Activity::forSubject($article)->get();
Activity::inLog('orders')->get();
```

## Setting the causer

Override the causer for a block of code:

```php
use Spatie\Activitylog\Facades\Activity;

Activity::defaultCauser($admin, function () {
    // all activities here are caused by $admin
});

// or set globally for the rest of the request
Activity::defaultCauser($admin);
```

## Disabling Logging

```php
activity()->withoutLogging(function () {
    // no activities logged here
});
```

## Accessing Changes and Properties

```php
$activity = Activity::latest()->first();

// Tracked model changes (set automatically by LogsActivity)
$activity->attribute_changes; // Collection: {"attributes": {...}, "old": {...}}

// Custom user data (set via withProperties)
$activity->properties; // Collection
$activity->getProperty('key'); // single value
```

## Custom Activity Model

Set `activity_model` in `config/activitylog.php` to a class that extends `Model` and implements `Spatie\Activitylog\Contracts\Activity`. Use a custom model for custom table names or database connections.

## Customizing Actions

The package uses action classes (`LogActivityAction`, `CleanActivityLogAction`) that can be extended and swapped via config:

```php
// config/activitylog.php
'actions' => [
    'log_activity' => \App\Actions\CustomLogActivityAction::class,
    'clean_log' => \App\Actions\CustomCleanAction::class,
],
```

Custom action classes must extend the originals. Override protected methods (`save()`, `beforeActivityLogged()`, `resolveDescription()`, etc.) to customize behavior.

## Configuration

Key config options in `config/activitylog.php`:
- `enabled`: Master on/off switch (env: `ACTIVITYLOG_ENABLED`)
- `clean_after_days`: Days to keep records for `activitylog:clean` command
- `default_log_name`: Default log name (string)
- `default_auth_driver`: Auth driver for causer resolution
- `include_soft_deleted_subjects`: Include soft-deleted subjects
- `activity_model`: Custom Activity model class
- `default_except_attributes`: Globally excluded attributes
- `actions.log_activity`: Action class for logging activities
- `actions.clean_log`: Action class for cleaning old activities

</laravel-boost-guidelines>
