---
name: mknx-best-practices
description: Apply MKNX project conventions when implementing or reviewing Laravel and Vue changes, including authorization, Inertia data, tables, tests, and technical guidance. Use alongside relevant framework skills.
---

# MKNX best practices

Follow [AGENTS.md](../../../AGENTS.md) for scope and approvals. Start with the [path map](../../../.ai/rules/index.md)
and use the [technical index](../../references/README.md) for behavior that crosses file boundaries.
For example, a Vue filter change can affect request validation, authorization scope and pagination.

1. Trace the behavior from the route through the request, permissions and resource to the consuming page.
   For a shared component, check its callers. Compare examples with current siblings before reusing them.
2. Load applicable framework skills for version-specific details. Keep MKNX decisions in the project rules.
3. During review, report discrepancies without editing. During implementation, make the smallest authorized
   change and check the affected contracts, including failure paths.
4. Report the checks performed, their results and any remaining uncertainty. For staged changes follow
   [staged commit review](../staged-commit-review/SKILL.md).
