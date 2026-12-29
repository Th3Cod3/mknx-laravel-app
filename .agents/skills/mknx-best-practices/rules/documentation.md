# Documentation ownership

- Keep repository-wide workflow, safety requirements and entry points in [AGENTS.md](../../../../AGENTS.md).
- Keep each project standard in one file under this skill's `rules/`. Map applicable globs to that file in the
  [path index](../../../../.ai/rules/index.md). Keep `.ai/rules/` limited to that index.
- Put worked examples in this skill's `references/` and shared procedures under `.agents/references/`.
  Link to the relevant rules and update the [technical index](../../../references/README.md) when moving guidance.
- Keep product requirements, operator instructions and migration history in `docs/`. Create documentation only
  when requested. Use synthetic data and keep exports, credentials and personal information out of examples.

When updating a pattern, check paths and commands against the same revision as the documentation. Label proposed
examples explicitly. If a guide refers to code in a later commit, keep that example with the implementation.

## Feature guides and data models

- Write `docs/features/` for people using the application. Start with a practical question. Explain the
  checks, outcomes, and exceptions in plain English. Use realistic examples at the boundaries and a
  Mermaid decision chart when the outcome depends on several checks. Use a Gantt chart when the
  question is about timing. Mark the instant being checked and explain which endpoints count.
  See the [worked documentation examples](../references/documentation.md).
- Document the implemented schema by domain in `docs/logic/data-model/`. Link each page from `readme.md`.
  Keep proposals in the design documents. Link feature guides and model references to each other when
  both exist. Keep each diagram on the page where it answers the reader's question.
- Start each domain page with a title, a short row of related links separated by `·`, and the record
  to start from. Follow the diagram with a worked example and a **Question / Where to look** table.
  Explain constraints, defaults, and failure cases that affect interpretation. Link to the migrations,
  models, or tests that establish the rules.

## Data model diagrams

- Use a top-to-bottom Mermaid `erDiagram`. Group the source by domain, with the main tables first.
  Include business columns, types, key markers, and nullability. Limit related tables to the fields
  needed to follow the example. Omit routine timestamps. Explain composite uniqueness in prose.
- Use green `#16a34a` for training access, purple `#8b5cf6` for plans, purchases, and billing, and blue
  `#3b82f6` for people and accounts. Use 3px borders for the main tables and 2px for related tables.
  Keep the theme's text and background colors.
- Put a horizontal Mermaid legend directly above the diagram. Use labeled nodes with transparent fills,
  matching borders, and invisible links (`~~~`). Include `accTitle` and `accDescr` in both blocks.
  Avoid repeating the color key or explaining standard database abbreviations in prose.
- Check the diagrams against the migrations, render in light and dark themes, and verify links and
  heading anchors in the revision being documented.

## Reference-style Markdown links

Use reference-style links in prose and tables under `docs/` and `.ai/drafts/`.

- Give internal links descriptive identifiers, such as `[training access][training-access]`.
- Number external citations in order of first use, starting with `[1]`. On an existing page, use the next
  available number for a new citation.
- Keep existing identifiers. Reuse the same identifier for a destination even when the link text changes.
- Put link definitions at the end of the document, one per line. Resolve relative paths from the document.

For example, in `docs/logic/data-model/access.md`:

```markdown
See the [training access guide][training-access] for examples.

[training-access]: ../../features/training-access.md
```
