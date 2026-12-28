---
name: staged-commit-review
description: Use for Git staging and commit review, including “stage the next change”, “split this up”, “review what's staged”, pre-commit security and docs checks, “leave this for release”, or “approved, commit it” during a review. Prepare one cohesive change, preserve partial staging and require explicit approval of the reviewed diff.
---

# Review one commit at a time

The user reviews the actual Git index before authorizing a commit. Keep a single independently useful change in view, including its tests, documentation, and necessary supporting files. Choose scope by behavior and dependencies, without a file or line quota.

## Interpret the request

| Request | Action |
| --- | --- |
| Review or validate | Read the index as it stands. Leave files and staging unchanged. If empty, say so and stop. |
| Prepare or split | Choose one independently useful change and stage it for review. Mention later groups briefly. |
| Revise | Apply only authorized fixes, recheck affected hunks, and present a fresh review. |
| Defer the current selection | Preserve the files, unstage only the deferred hunks, verify what remains and stop. Keep it out of later selections until requested. |
| Approve and commit | Follow the approval checks below. |

Interpret short replies in context. “Yes, include the docs” authorizes staging those docs. “Looks good” alone is ambiguous. If “ignore” could mean leaving a finding unresolved or deferring the whole change, clarify before altering staging. Deferral requires no `.gitignore` edit.

## Protect existing work

Follow the active worktree's instructions. Confirm root, common Git directory, branch and HEAD. Inspect `git status --short`, `git diff --cached --stat` and `git diff --stat`. Check both sides of partially staged files and look for untracked dependencies. Stop before changing an unmerged index or interfering with a merge, rebase or cherry-pick.

Before regrouping a nonempty index, record the base HEAD and `git write-tree` ID. For longer deferrals save a private `git diff --cached --binary --full-index` patch outside the repo with owner-only permissions. An unreferenced tree can be garbage-collected. Never print sensitive contents. If unrelated work is staged, get consent before displacing it unless regrouping was already authorized.

- **Stage:** state the scope. Include implementation, required schema/config, tests and user-facing docs together. Check navigation and documentation links. Keep independent refactors, release tools and local data out. If a necessary dependency is missing, include it within scope or explain the blocker.
- **Mixed files:** use selected hunks from `git diff -- path` with `git apply --cached --check` then `git apply --cached`. For deferral, reverse only the selected hunks from `git diff --cached -- path` using `--cached --reverse` after checking. Use `git restore --staged -- path` only when every staged hunk in that path belongs to the deferred change.
- **Verify:** compare the staged and unstaged diffs with the intended selection. Never use blanket staging, hard resets, whole-index restores, or stashing to simplify selection. Preserve the user's files and running services.

## Review the staged snapshot

- Record worktree, branch, HEAD and `git write-tree` before review. Inspect `git diff --cached` and use `git show :path` for exact contents and line numbers. Check correctness, failure handling, regressions, missing dependencies, data integrity, rollback and test coverage. Verify that the change works with the staged versions of its dependencies.
- Check security and privacy: input validation, authorization, trust boundaries, privileges, secrets, sensitive logs, exposed services and destructive operations. Distinguish introduced risks from pre-existing configuration. For dependency changes, check the staged lockfiles with the applicable audit tools. Identify unavailable checks and avoid claims of complete security.
- Compare docs with staged behavior: prerequisites, commands, arguments, defaults, errors, side effects, safety guidance and links. Separate historical observations from verified facts. Report gaps; edit only when authorized.
- Run `git diff --cached --check` and focused tests or static checks. Use disposable data. When working files differ, test the full staged snapshot below with matching dependencies. Keep formatters and generated files away from unrelated edits. Label working-tree-only checks and missing tools explicitly.
- Recheck the recorded identifiers and diff after checks. If the selection changed, review the new diff before presenting it. Do not silently restore a previous selection.

### Export the full staged snapshot

`git archive` honors `export-ignore` and omits tests and project guidance. Use it to verify release contents.
For review, run these commands from the worktree root with `tree` set to the recorded `git write-tree` ID:

```bash
snapshot=$(mktemp -d) || exit 1
GIT_INDEX_FILE="$snapshot/index" git read-tree "${tree:?Set the reviewed tree ID}" || exit 1
GIT_INDEX_FILE="$snapshot/index" git checkout-index --all --prefix="$snapshot/source/" || exit 1
```

Run checks in `$snapshot/source` with an isolated test configuration. Remove the temporary directory afterward.
Keep `GIT_INDEX_FILE` scoped to the two commands so later Git operations use the real index.

## Present and wait

Keep the summary proportional. Lead with material findings in severity order, citing staged `path:line`, impact and a practical fix. Distinguish blockers from optional improvements. If none were found, state the scope checked. Use this compact format:

- **Recommendation:** Ready for approval / Fix first / Verification incomplete — reason
- **Proposed commit:** `type(scope): summary` (follow repository conventions)
- **Scope:** behavior, files or groups, diff totals, important exclusions
- **Security / docs:** specific findings or checks, remaining gaps
- **Verification:** passed, failed and skipped checks; staged snapshot or working tree
- **Reviewed:** branch, HEAD, index tree. Awaiting approval; no commit made.

Retain full identifiers in conversation context. For review-only requests omit the approval prompt. For deferrals report only what was set aside, what remains staged and any backup location.

Stop for explicit approval of this exact change. Approval to stage, review, fix, or plan is separate from permission to commit. A request for edits starts another review cycle.

## After approval

1. Require explicit permission to commit this reviewed selection. Immediately compare the worktree root, branch, HEAD and `git write-tree` with the review. Unstaged edits alone do not invalidate approval. If any identifier differs or is unknown, stop. Show the difference (e.g. `git diff <reviewed-tree> <current-tree>`), re-review and request fresh approval. Never restage to force a match.
2. With a match, use `git commit -m` with the approved message, no paths, automatic staging or hook bypasses. If a hook fails, inspect the index and working tree and report the failure. Re-review changes before retrying.
3. Verify `HEAD^` against the reviewed base and `HEAD^{tree}` against the reviewed tree. Report the hash, any mismatch and remaining status. Never undo, amend or push without separate authorization. Each later commit needs its own review and approval.
