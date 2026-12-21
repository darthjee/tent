# Issue: Split docs/agents/dev-app.md into hub + section files

## Description
Part of Epic #362. This is a documentation-only restructure of `docs/agents/dev-app.md`, owned by the `architect` agent.

## Problem
`docs/agents/dev-app.md` is 414 lines long, over the 300-line threshold flagged in the parent Epic (#362).

## Expected Behavior
- `docs/agents/dev-app.md` stays at the same path as a hub file (overview + links).
- Its content lives in `docs/agents/dev-app/<section>.md` files, each under 300 lines, with no information lost.
- Every inbound link and anchor resolves. No compatibility shim is added.

## Solution
Follow the hub-and-sections convention agreed in #362.

Section files:
- `backend.md`
- `frontend.md`
- `testing.md` (PHPUnit and Jasmine)
- `end-to-end-harness.md` (the whole harness section as a single file, about 195 lines)
- `ci.md`
- `docker-compose.md`

Inbound references to update (re-grep before editing):
- Links to `#end-to-end-harness-production-image`: `AGENTS.md`, `.claude/agents/harness.md`, `docs/agents/architecture.md` (two) and `docs/agents/folder-structure.md`.
- Plain file links that can stay on the hub: `AGENTS.md` table, `.claude/agents/architect.md`.
- Plain path in a comment: `harness/run.sh`.

Outbound links in moved content (`architecture.md#...` and in-page anchors) must be adjusted for their new location.
