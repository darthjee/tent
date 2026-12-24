# Plan: Generate spec: first-run configuration flow for Tent

Issue: [407-generate-spec-first-run-configuration-flow-for-tent.md](../issues/407-generate-spec-first-run-configuration-flow-for-tent.md)

## Overview

Generates the spec hub for the first-run-configuration epic (#406): creates `docs/agents/specs/first-run-configuration-flow-for-tent/specs.md` plus two seeded outline parts (`backend-design.md`, `frontend-design.md`) for the later enhancement sub-issues to refine, and registers the spec in `docs/agents/specs.md`.

## Context

Issue #407 is the "generation" sub-issue of the Flow A split of #406 (first-run configuration flow for Tent: a setup UI, backend endpoints, and lock-in protection shown/enforced when Tent has no configuration yet). This issue's job is only to create the spec hub and stub its two parts as outlines — full design prose is the job of the two enhancement sub-issues that follow (backend design, frontend design). The hub tracks pipeline status (`Drafting` → `Ready` → `Implementing`) and a `## Fold map` that says where the finished design eventually lands under `docs/agents` once the (not-yet-split) fold issue retires the spec.

## Implementation Steps

### Step 1 — Create the spec hub and seed its two parts

Create `docs/agents/specs/first-run-configuration-flow-for-tent/` with:

- **`specs.md`** (the hub): pipeline fields directly under the H1 (`- **Status:** Drafting`, `- **Origin:** #406`, `- **Folded by:** the sub-issue of #406 that carries the fold type label` — literal text, never a number, since the fold issue doesn't exist yet). A `## Parts` section listing both parts below. A `## Fold map` table (per `docs/agents/specs.md`'s documented two-column format) mapping each part to its eventual destination under `docs/agents`, or `drop`.
- **`backend-design.md`**: heading outline with a one-line summary per concern — lock detection & backward-compat backfill; path correctness (keys off `source/source/index.php`'s `$configFile = __DIR__ . '/configuration/configure.php'`, not any Docker-volume assumption); configuration storage format (a safe declarative format + loader, never generated executable PHP); setup API endpoints (submit + status-check); access model (no auth before lock, "first to arrive configures it"); concurrency (atomic write-then-rename + mutual exclusion on the lock).
- **`frontend-design.md`**: heading outline with a one-line summary per concern — when the wizard shows (driven by the status-check endpoint); stack and location (Vite/React, but a new production frontend for Tent itself, distinct from the `dev/frontend/` sample app); screens/flow and single-call submission (no partial server-side state on an interrupted session); error handling for a lock-race rejection.

Each part is an outline (headings + one-line summaries), not finished prose — see "Scope boundaries" in the issue body for why.

### Step 2 — Register the spec in the index

Add a row to `docs/agents/specs.md`'s `## Active specs` table: spec name linking to the hub, a one-line summary of the epic's purpose, status `Drafting`.

## Files to Change

- `docs/agents/specs/first-run-configuration-flow-for-tent/specs.md` — new hub file
- `docs/agents/specs/first-run-configuration-flow-for-tent/backend-design.md` — new part file
- `docs/agents/specs/first-run-configuration-flow-for-tent/frontend-design.md` — new part file
- `docs/agents/specs.md` — add the index row for the new hub

## Notes

- Planned without the declared spec at `docs/agents/specs/first-run-configuration-flow-for-tent/specs.md` by user choice in discuss-issue — expected here, since creating that very file is this issue's own deliverable.
- Docs-only change: no source code, no CI job in `.circleci/config.yml` is scoped to `docs/agents/**`, so no `## CI Checks` section applies.
