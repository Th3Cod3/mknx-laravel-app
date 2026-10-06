# Guidelines for Git Commits

## Commit Message Structure

We use the following structure for commit messages:

```text
<type>[(<scope>)]: <short summary>

[<Detailed description>]
```

**Example:**

```gitcommit
feat(user): add vehicle export API endpoint

Implements a new `/api/v1/user/export` endpoint for CSV export.
Includes validation and pagination.

Closes #123
```

> [!TIP]
>
> Keep the `<short summary>` under 72 characters for better readability in logs.
>
> A `short summary` should describe _what_ was changed, while the `detailed description` can explain _why_ and _how_.

### Type

The `<type>` indicates the nature of the commit. Common types include:

- `feat`: A new feature
- `fix`: A bug fix
- `text`: Text changes only
- `docs`: Documentation changes
- `style`: Code style changes (formatting, missing semi-colons, etc.)
- `refactor`: Code changes that neither fix a bug nor add a feature
- `test`: Adding or updating tests
- `chore`: Changes to the build process or auxiliary tools
- `perf`: Performance improvements
- `ci`: Changes to CI configuration files and scripts

### Scope

The `<scope>` is optional and indicates the domain of the codebase affected by the commit.

We also have some technical scopes that are not tied to a specific domain:

- `api`
- `middleware`
- `auth`
- `database`
- `routing`
- `tests`
- `ui`
- `build`
- `config`
- `i18n`

We can also combine a domain and technical scope, e.g., `leason-api`, `user-ui`.
