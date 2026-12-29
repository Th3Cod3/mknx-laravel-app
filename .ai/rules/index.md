# Rules by file path

Follow every matching row. `**` matches zero or more directories; braces list alternatives.

| Paths | Rule |
| --- | --- |
| `docker-compose.yml`, `.docker/**` | [Docker rules](../../.agents/skills/mknx-best-practices/rules/docker.md) |
| `AGENTS.md`, `.agents/**`, `.ai/rules/**`, `.ai/drafts/**`, `docs/**` | [Documentation ownership](../../.agents/skills/mknx-best-practices/rules/documentation.md) |
| `app/**/*.php`, `bootstrap/**/*.php`, `config/**/*.php`, `database/**/*.php`, `routes/**/*.php` | [Laravel](../../.agents/skills/mknx-best-practices/rules/laravel.md) |
| `resources/js/**` | [Vue and Inertia](../../.agents/skills/mknx-best-practices/rules/vue.md) |
| `tests/**`, `phpunit.xml` | [Testing](../../.agents/skills/mknx-best-practices/rules/testing.md) |
| `app/Http/{Controllers,Middleware,Resources}/**`, `resources/js/**` | [JSON resources](../../.agents/skills/mknx-best-practices/rules/json-resources.md) |
| `app/Enums/**`, `lang/**`, `app/Http/{Controllers,Requests,Resources}/**`, `resources/js/**` | [Frontend enum options](../../.agents/skills/mknx-best-practices/rules/enum-options.md) |
| `app/Http/Requests/**` | [Form request validation and casting](../../.agents/skills/mknx-best-practices/rules/form-requests.md) |
| `app/**/*.php`, `bootstrap/**/*.php`, `routes/**/*.php`, `tests/**/*.php` | [HTTP status codes](../../.agents/skills/mknx-best-practices/rules/http-status-codes.md) |
