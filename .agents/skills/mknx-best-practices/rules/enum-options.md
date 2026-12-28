# Frontend enum options

- Use `App\Enums\Concern\LangOptions` for string-backed enums presented to the frontend. Put display labels in `label()`, and use backing values such as `PlanKind::StampCard->value` as keys in PHP translation arrays.
- Use `Enum::getAsArray()` for all available choices. In resources, serialize each enum case with `->toArray()` to produce `{ value, name }` instead of returning its backing value or defining a separate label field.
- Use `name` for display and `value` for comparisons and request payloads. Form requests receive backing values on the wire and may parse them into enum cases for PHP code; storage and provider requests use backing values.
