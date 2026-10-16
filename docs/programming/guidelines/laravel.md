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
User::where('id', $comparisonId)->update(['status' => 'failed']);
```

The explicit field makes it clear which identifier the code reads or updates.

## Model properties and typing

- Do not maintain `@property`, `@property-read`, or `@property-write` PHPDoc lists on models. Database columns, casts,
  accessors, and relationship methods are the source of truth.
- Use IDE Helper for IDE autocomplete metadata. Run `docker compose exec web composer ide`; model metadata is generated
  into the separate, ignored `_ide_helper_models.php` file with `--nowrite`, rather than added to model source files.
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

- Run project commands through Docker Compose `web`. Format changed PHP files with `composer format` and check the
  affected code with Larastan through `composer types:check` or a focused PHPStan invocation.
- Generate IDE metadata and route helpers against a schema matching the current migrations. Do not reset an existing
  database merely to generate metadata; an isolated fresh database can be used instead.
