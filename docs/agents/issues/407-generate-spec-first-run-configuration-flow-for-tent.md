# Issue: Generate spec: first-run configuration flow for Tent

**Spec hub:** [docs/agents/specs/first-run-configuration-flow-for-tent/specs.md](docs/agents/specs/first-run-configuration-flow-for-tent/specs.md)

## Description

Issue #406 is an Epic: when Tent is first installed and has no configuration, it should guide the operator through an initial setup instead of running unconfigured. That setup needs a frontend wizard, backend API endpoints, and lock-in protection so the configuration can never be changed again through this flow once it's set — including correct behavior for installs that were already configured before this epic existed.

This issue generates the spec for #406. The spec hub is the path in this issue's `**Spec hub:**` pointer.

## Scope boundaries

The generation issue seeds structure, not finished prose: for each part (`backend-design.md`, `frontend-design.md`), write the heading outline with a one-line summary per concern (the bullet points listed under "What to do" below), not fully-written-out design prose. Full detail is the enhancement issues' job — they refine each part in place. This keeps the generation issue small and mechanical, and avoids the two enhancement issues having to overwrite placeholder prose rather than extend an outline.

## What to do

- Create the hub and its parts at the path in this issue's pointer. Split the spec into the parts the discussion agreed on, and list them under `## Parts` in the hub.
- Start the hub's `## Fold map`: map every part or section to a destination under `docs/agents`, or to `drop`. Later issues refine it.
- Set the hub `Status` to `Drafting`.
- Set the hub's `**Folded by:**` to "the sub-issue of #406 that carries the fold type label". Never write a literal issue number there: the fold issue's number is not known when this issue is drafted.
- Add the row for the hub to `docs/agents/specs.md`.
- Seed two parts for the enhancement issues to refine:
  - `backend-design.md` — lock detection/backfill, the declarative configuration storage format and its loader, the setup API endpoints, the no-auth access model, and the atomic-write/concurrency handling.
  - `frontend-design.md` — the setup wizard UX (screens, flow, and how it calls the setup API), built with the project's Vite/React stack.

## Acceptance criteria

- The hub exists at the pointer path and every part it lists exists.
- The hub has `Status: Drafting`, a `## Fold map` and a `**Folded by:**` line that names the fold sub-issue by its label.
- `docs/agents/specs.md` has the row for the hub.

## Edge cases

- **`docs/agents/specs.md` row format**: already fixed by the index's existing table — `| Spec | Summary | Status |`. No new decision needed: `Summary` is a one-line description of this epic's purpose, `Status` is `Drafting` at this stage.

## Dependencies

None — this is the first sub-issue of the split.
