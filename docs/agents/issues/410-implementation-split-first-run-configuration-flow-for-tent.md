# Issue: Implementation split: first-run configuration flow for Tent

**Spec hub:** [docs/agents/specs/first-run-configuration-flow-for-tent/specs.md](docs/agents/specs/first-run-configuration-flow-for-tent/specs.md)

## Description

Issue #406 is an Epic for a first-run configuration flow for Tent. The backend and frontend design were written by the enhancement sub-issues of this split.

This is the implementation split for #406. The spec was written by the earlier sub-issues of the split. The spec hub is the path in this issue's `**Spec hub:**` pointer. Read the hub first; it is the source of truth.

## What to do

- Once the hub is `Ready`, run `/arcanum-split-issue` on this issue. That is the spec-driven split: it breaks the work into implementation issues that implement the spec's sections.
- Set the hub's `Status` to `Implementing`.

## Acceptance criteria

- The hub's `Status` is `Implementing`.
- This issue has been split into implementation sub-issues that carry the same pointer.

## Decisions

The usual checklist (scope boundaries, alternative solutions, edge cases, backward compatibility, performance & security) is already settled in full by the epic (#406) and by the spec hub's `backend-design.md`/`frontend-design.md` — there is nothing left open at this split-trigger stage; `/arcanum-split-issue` will derive the real implementation sub-issues directly from those specs.

One scoping call for the sub-issues this split produces: any verification/analysis tooling written for this flow (e.g. checking the setup wizard/API end-to-end, or validating a submitted configuration beyond the basic shape checks already specified in `backend-design.md`) should, for now, only detect and report problems — it must not attempt to automatically fix or remediate what it finds. Auto-remediation is explicitly deferred to a later issue, once the detection/reporting side exists and its findings are understood. `/arcanum-split-issue` should carry this constraint into whichever sub-issue covers setup-flow verification.

The `frontend-design.md` part introduces a new top-level `frontend/` directory; ownership is already settled there too — the `frontend` specialist agent owns it, since it is the same React/Vite/Jasmine stack as `dev/frontend/`.

## Dependencies

Blocked by both enhancement sub-issues of #406 (backend design, frontend design) — the hub must be `Ready` before this split can run.
