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
