# Plan: Generate spec: release script

Issue: [427-generate-spec-release-script.md](../../issues/427-generate-spec-release-script.md)

## Overview
Write the release-script spec (a hub and three parts) from the design in #426, and register it in the specs index. Documentation only, owned by the architect.

## Context
#426 holds the agreed design; read it with `gh issue view 426`. The hub path comes from the issue's `**Spec hub:**` pointer. The hub format, the `## Fold map` syntax and the `Status` vocabulary are those of pipeline specs; the previous one is in git history (commit `b83fbd8`).

## Implementation Steps

### Step 1 — Write the three parts
Create `release-flow.md`, `ci-and-recovery.md` and `testing-and-repo-changes.md`, carrying over every decision of #426 into the part that owns it, as listed in the issue.

- Check each statement about the repository against `scripts/bump_version.sh`, `.circleci/config.yml`, `.gitignore` and `docker-compose.yml`, and write what the code does where they differ.
- Make each part stand alone: no dependency on #426 or the Pidgey repository, and no local paths.
- Do not refine the design (#428, #429). End a part with `## Open points` for what #426 leaves open, including the two the issue names.

### Step 2 — Write the hub and the index row
Create `specs.md` with the field bullets (`Status: Drafting`, `Origin: #426`, `Folded by: #431`) directly under the H1, then `## Goal`, `## Scope`, `## Decisions`, `## Parts` and `## Fold map` with the rows given in the issue. Add the row to `docs/agents/specs.md` with `Drafting` as its status.

Check that the fold map covers every part and hub section, that each decision of #426 is in a part, and that relative links resolve.

## Files to Change
- `docs/agents/specs/release-script/specs.md` — new hub
- `docs/agents/specs/release-script/release-flow.md` — new part
- `docs/agents/specs/release-script/ci-and-recovery.md` — new part
- `docs/agents/specs/release-script/testing-and-repo-changes.md` — new part
- `docs/agents/specs.md` — index row

## Notes
- planned without the declared spec at `docs/agents/specs/release-script/specs.md` by user choice in discuss-issue (this issue creates it).
- The changes are Markdown only, so no test or lint job covers them.
