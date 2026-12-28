# Form request validation and casting

- Use the installed Rensei package (`jbboehr\Rensei\Parse`) to normalize values returned by `validated()` and `safe()` instead of casting them in controllers. Choose the parser that matches the field, such as `Parse::string()`, `Parse::integer()`, `Parse::boolean()`, `Parse::accepted()`, or `Parse::enum()`.
- Keep the Laravel validation rules that define the input contract alongside the parser: required and nullable rules, bounds, enum rules, and `integer` or `numeric` where needed for numeric comparisons. These rules also let Wayfinder infer the wire types.
- Parsers do not change `input()` or `all()`. For example, a request sends a backing value for an enum, and `validated()` returns the enum case. Read parsed data only after validation.
- Use `Parse::dateTime()` when the consumer needs a date object. Specify the timezone for date and time input that does not include an offset.
- Keep money under decimal validation and decimal storage. Do not use `Parse::float()` for amounts that require exact decimal precision.
