# Laravel Code Style Guidelines

## Model identifiers

- Use explicit model identifier fields and query columns instead of Eloquent's generic key helpers, such as `getKey()`,
  `getKeyName()`, and `whereKey()`.
- Use `$model->id` and `Model::where('id', $id)` for models whose identifier is `id`. If a model uses a different
  identifier, write its actual column name explicitly.

For example:

```php
User::where('id', $comparisonId)->update(['status' => 'failed']);
```

The explicit field makes it clear which identifier the code reads or updates.
