# Laravel Code Style Guidelines

## Model identifiers

- Use UUIDv7 primary keys for `User` and domain models, generated through Laravel's `HasUuids` trait. Do not assign
  integer IDs or UUIDv4 IDs to those models in application code, factories, or seeders.
- Models under `app/Models/Auth/` (`Permission`, `Role`, and `Passkey`) and `app/Models/ActivityLog/Activity` use
  auto-incrementing integer primary keys. Laravel infrastructure tables retain their framework-managed keys.
- Match foreign-key types to the referenced model: use UUIDs for user/domain references and integers for permission/role
  references. Passkey user references and activity-log subject/causer references to user/domain models remain UUIDs.
- Keep external provider identifiers separate from internal primary keys and preserve their original format.
- Use explicit model identifier fields and query columns instead of Eloquent's generic key helpers, such as `getKey()`,
  `getKeyName()`, and `whereKey()`.
- Use `$model->id` and `Model::where('id', $id)` for models whose identifier is `id`. If a model uses a different
  identifier, write its actual column name explicitly.

For example:

```php
User::query()->where('id', $userId)->firstOrFail();
```

The explicit field makes it clear which identifier the code reads or updates.

## Authenticated users

- Use `requiredAuthUser()` from `bootstrap/helpers.php` to retrieve the authenticated `App\Models\User` in controllers and
  Form Requests for endpoints protected by `auth` middleware, and in actions/services called by those endpoints. Verify the
  endpoint's middleware before replacing nullable user access. The helper returns a non-null `User` and aborts with HTTP
  `401` when no application user is authenticated.
- Do not repeat `$request->user()` followed by a null check or an `abort_unless` guard. Use the helper directly:

```php
$user = requiredAuthUser();
$user = requiredAuthUser()->refresh(); // When fresh model attributes are needed.
```

- Keep authentication middleware and authorization policies or permission checks in place; the helper supplies the user,
  while those checks determine what the user may do.
- Permission and policy checks in protected Form Requests also use `requiredAuthUser()`. If a request needs authentication
  only, its `authorize()` method can return `true` and rely on the route's `auth` middleware.
- Keep nullable user access on guest-capable endpoints and middleware shared with public pages, such as checkout-start
  redirects and Inertia's shared authentication data.
- Shared helpers are loaded through Composer's `autoload.files`; do not manually include the helper file in application code.

## Model properties and typing

- Do not maintain `@property`, `@property-read`, or `@property-write` PHPDoc lists on models. Database columns, casts,
  accessors, and relationship methods are the source of truth.
- Use IDE Helper for IDE autocomplete metadata. Follow the [metadata generation instructions](docker.md#development-and-verification).
  Use `--nowrite` to keep model metadata in the ignored `_ide_helper_models.php` file.
- Let Larastan infer model properties from migrations, casts, accessors, and relationships. Generated IDE metadata must
  not be required for static analysis to understand model properties.
- Keep PHPDoc generics that express types PHP cannot declare natively, such as relationship targets, accessor value
  types, and model factory types. These are different from duplicating a model's properties.

```php
/** @return BelongsTo<Purchase, $this> */
public function purchase(): BelongsTo
{
    return $this->belongsTo(Purchase::class);
}
```

- Do not declare a relationship non-null through a property annotation. Handle a missing relationship explicitly where
  necessary, using a guard, a meaningful exception, or an appropriate query such as `firstOrFail()`.
- When Larastan cannot infer a field, check the migration, column name, cast, and relationship definition first. Use
  explicit migration callbacks when an arrow callback prevents schema inference. Do not add property PHPDocs, fake
  casts, raw SQL, or ignored errors just to suppress the finding.

## Relationship query callbacks

- When relationship inference fails in `whereHas`, `whereDoesntHave`, their `orWhere...` variants or
  `whereHasMorph`, use a regular `function` closure to scope the type hint to the inner query.
- Type the callback parameter as `Illuminate\Database\Eloquent\Builder`. Declare the related model with
  `/** @var Builder<RelatedModel> $query */` inside the closure, immediately before using the builder.
- Use `@param` for named function and method parameters.
- Use the model queried by the relationship, not the outer query's model. For example, a user's `roles` callback uses
  `Builder<Role>`, while their `person` callback uses `Builder<Person>`.
- Declare a native return type. Use `void` when the callback only modifies the query, as in this example:

```php
use App\Models\Auth\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

User::query()->whereDoesntHave(
    'roles',
    function (Builder $query): void {
        /** @var Builder<Role> $query */
        $query->whereIn('name', ['admin', 'developer']);
    },
);
```

- Keep relationship typing local to the callback and match its actual related model. This scoped builder annotation is
  permitted for relationship inference; do not use it to hide an incorrect model or invalid query, or add model-property
  annotations or ignored errors to force inference.

## Fillable attributes and casts

- Write each `$fillable` attribute on its own line in a multiline array, with trailing commas. Apply the same formatting
  to arrays passed to Laravel's `#[Fillable(...)]` attribute.
- Define casts in the model's `casts()` method, with one entry per line in a multiline array and trailing commas,
  including arrays with a single entry. Use enum, decimal, and date/time casts for the actual domain values;
  do not change a cast solely to satisfy static analysis.

```php
protected $fillable = [
    'purchase_id',
    'billing_subscription_id',
    'provider_resource_id',
];
```

## Validation and actions

- Validate application endpoint input in Form Requests. Controllers pass validated input to actions or services, which
  enforce business invariants.
- Fortify contract actions such as `CreateNewUser` may validate input directly, following Fortify's integration pattern.
- Reuse shared validation concerns for names, email addresses, and passwords. Avoid repeated validation passes for the
  same fields.
- Keep email uniqueness enabled by default in shared profile rules. A flow with explicit duplicate-email handling may
  opt out of the validation rule, but must still enforce account uniqueness and its identity-review business rules.

## Seeders

- Make seeders repeatable without duplicating people, purchases, payments, subscriptions, or access grants. Use stable
  lookup attributes and allow models to generate their own primary keys.
- Preserve staff edits, existing passwords, purchase snapshots, and access-balance changes when reseeding.
- Include demo data automatically only in the local environment. Keep demo accounts and options clearly identifiable,
  and use synthetic provider references without calling payment providers.
- Keep demo states internally consistent: unsuccessful or pending payments do not grant access, and paid historical
  purchases can retain access even when their option is no longer available for new purchases.
- When seeding permissions with model events disabled, explicitly clear the permission cache after changes.

## Verification

- Follow the [project command rules](docker.md). Format changed PHP files with `composer format` and check the
  affected code with Larastan through `composer types:check` or a focused PHPStan invocation.
- Generate IDE metadata and route helpers against a schema matching the current migrations. Do not reset an existing
  database merely to generate metadata; an isolated fresh database can be used instead.
