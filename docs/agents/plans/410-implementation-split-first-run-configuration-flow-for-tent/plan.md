# Plan: Implementation split: first-run configuration flow for Tent

Issue: [410-implementation-split-first-run-configuration-flow-for-tent.md](../issues/410-implementation-split-first-run-configuration-flow-for-tent.md)

## Overview

This issue carries no code change of its own. It triggers the spec-driven split of the first-run configuration epic (#406) into its real implementation sub-issues, now that the spec hub is `Ready`.

## Context

Issue #406 is an Epic for a first-run configuration flow for Tent. Its backend and frontend designs were written by the enhancement sub-issues of this split (#408, #409), and the spec hub is now `Ready`. This issue is the implementation-split trigger: it re-splits itself into the concrete implementation sub-issues that will build the setup wizard and backend API.

Spec: [First-run configuration flow for Tent](../specs/first-run-configuration-flow-for-tent/specs.md)
Spec revision: `sha256:066c4f5d95e92ff1fda6a2a2171c1b72082b1b807f5537369b6a21ee3c4b86d7`
The spec wins on technical detail; the issue on scope.

## Implementation Steps

### Step 1 — Run the spec-driven split

Run `/arcanum-split-issue` on this issue (#410). It detects the spec-hub pointer and runs a spec-driven split, deriving implementation issues from `backend-design.md` and `frontend-design.md`'s sections rather than from free-form discussion. Carry forward the scoping note already recorded on this issue: any verification/analysis tooling a resulting sub-issue introduces for the setup flow (e.g. an end-to-end check of the wizard/API, or validation of a submitted configuration beyond the basic shape checks already in `backend-design.md`) must, for now, only detect and report problems — not auto-remediate them.

### Step 2 — Flip the hub to Implementing

Set the spec hub's `Status` to `Implementing` in `docs/agents/specs/first-run-configuration-flow-for-tent/specs.md`, now that the implementation sub-issues exist. This unblocks the fold issue (#411) once those sub-issues land.

## Files to Change

- `docs/agents/specs/first-run-configuration-flow-for-tent/specs.md` — `Status: Ready` → `Status: Implementing`.
- No other files: the implementation issues created by Step 1 carry their own plans; nothing in `source/`, `frontend/`, `dev/`, `dockerfiles/`, `scripts/` or `harness/` changes as part of #410 itself.

## Notes

- No specialist agent owns code work for this issue — it is a pure process/coordination step, handled by the architect.
- The real backend/frontend/harness implementation work is scoped and planned separately, inside whichever sub-issues `/arcanum-split-issue` creates.
