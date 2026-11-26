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
- **Frontend**: Vue 3 + Vuetify 4 + Pinia — SPA, API-driven, responsive.

## 4) Repository Layout & Naming

Mirror Laravel responsibilities per domain.

### 4.1 Backend

```text
app/
  Models/
    {domain}/{ModelName}.php
    {domain}/Policies/{ModelName}Policy.php
    {domain}/Observers/{ModelName}Observer.php
  Http/
    Controllers/{domain}/{ModelName}Controller.php
    Requests/{domain}/{Action}{ModelName}Request.php
    Resources/{domain}/{ModelName}Resource.php
  Console/Commands/{domain}/{Verb}{Task}.php
  Services/{domain}/{ServiceName}.php
  Actions/{domain}/{ActionName}.php

routes/
  v1/{domain}.php
  auth/{domain}.php

database/
  migrations/
  seeders/
```

- **Model**: singular `StudlyCase` (example: `Vehicle`)
- **Controller**: `{ModelName}Controller`
- **Request**: `{Action}{ModelName}Request` (`Store|Update|BulkUpdate|Import`)
- **Resource**: `{ModelName}Resource` or `{ModelName}SimpleResource`

### 4.2 Frontend

> The folder is `components`.

```text
resources/js/
  components/
    cards/{domain}/{Name}Card.vue
    forms/{domain}/{Name}Form.vue
    general/{Name}.vue
    layouts/{Name}.vue
    modals/{domain}/{Name}Modal.vue
    pages/{domain}/{PageName}.vue
    tables/{domain}/{Name}Table.vue
  composables/{domain}/use{Name}.js
  stores/{domain}/{name}Store.js
```

- Use `PascalCase` component names (example: `VehicleTable.vue`).
- Keep shared API logic in composables/stores.
- Follow [Vue frontend guidelines](docs/programming/guidelines/vue.md) for page composition, Vuetify-first components,
  and shared theme tokens.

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

- After changing `/config/permissions.php`, run:
  - `docker compose exec web php artisan user:update-permissions`

---

## 8) API & Routing Conventions

- Route names: `{model|domain}.[{relationship}.]action`
- Prefer resourceful controllers;
- Return Resources (include pagination metadata where applicable).
- Keep error responses consistent JSON shape.

---

## 9) Testing Guidelines

- Follow `docs/programming/guidelines/testing.md`.
- Permission tests must cover both permission grants and manageability scope constraints.
- Run project commands through Docker Compose `web`, for example: `docker compose exec web php artisan test`.

---

## 10) Security, Privacy, and Data Handling

- Do not read `.env`.
- Mask/avoid PII in logs and API resources.
- Enforce policies/guards at controller boundary.
- Do not expose admin-only fields in resources.

---

## 13) Documentation Audience Split

Documentation is at `/docs`

===

<laravel-boost-guidelines>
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

=== wayfinder/core rules ===

# Laravel Wayfinder

Use Wayfinder to generate TypeScript functions for Laravel routes. Import from `@/wayfinder/` (controller namespaces) or `@/wayfinder/routes/` (named routes).

=== inertia-vue/core rules ===

# Inertia + Vue

Vue components must have a single root element.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

</laravel-boost-guidelines>
