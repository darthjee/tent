# Plan: Enhance spec: release testing and repository changes

Issue: [429-enhance-spec-release-testing-and-repository-changes.md](../../issues/429-enhance-spec-release-testing-and-repository-changes.md)

## Overview
Write the decisions of the issue into the release script spec, remove the open points and mark the spec `Ready`. Documentation only: no code, CI or Compose change.

## Context
The decisions are under `## Solution` > `### Decisions` in the issue. This is the last open enhancement of #426 (#428 is closed).

Spec: [Release script](docs/agents/specs/release-script/specs.md)
Spec revision: `sha256:b128c94dc287133fe43db049e295ddf57d322edfb65fffbe10d9178986dd19e7`
The spec wins on technical detail; the issue on scope.

## Implementation Steps

### Step 1 — Refine the testing part
Fold every subsection of the issue's `### Decisions` (except `Hub status`) into `testing-and-repo-changes.md`:

- `## Testing`: images and names table, Compose service and CircleCI job wiring, test layout, stubs, timeouts by counted poll intervals, confirmations on standard input, scenarios, accepted macOS coverage gap, no credentials or network, no `shellcheck` job.
- `## Changes to existing files`: how `bump_version.sh` becomes portable and checks before writing; the tag filter regex; the finding on `dev/frontend/dist/` (no preflight or `.gitignore` change).
- `## Documentation`: what the runbook must add (discard `dev/frontend/dist/` changes, run `--dry-run` after changing the scripts), the `scripts_tests` command in `AGENTS.md` and the `scripts_test` job in `docs/agents/dev-app/ci.md`.
- Add `## Ownership` with the agent table.
- Remove `## Open points`.

Do not copy the issue's "only the spec changes in this issue" note: it is about this issue, not the design.

Relies on: [testing-and-repo-changes.md](../../specs/release-script/testing-and-repo-changes.md#open-points)

### Step 2 — Keep the hub and index consistent
In `specs.md`, set `Status` to `Ready`. In `docs/agents/specs.md`, set the release script row to `Ready`. Check that the `## Fold map` still covers every part and hub section: the `testing-and-repo-changes.md` row maps the whole part, so no change is expected.

Check that `release-flow.md` and `ci-and-recovery.md` do not contradict the new text.

Relies on: [specs.md](../../specs/release-script/specs.md#fold-map)

## Files to Change
- `docs/agents/specs/release-script/testing-and-repo-changes.md` — settle the open points.
- `docs/agents/specs/release-script/specs.md` — status `Ready`.
- `docs/agents/specs.md` — status `Ready` in the index row.

## Notes
- `docs/agents/` belongs to the `architect` agent, so no specialist is involved.
- The `AGENTS.md`, `.gitignore`, CI and script changes described by the spec belong to the implementation split (#430), not to this issue.
