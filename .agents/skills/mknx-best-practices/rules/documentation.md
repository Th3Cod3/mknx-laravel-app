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
