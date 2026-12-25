# Issue: Fold spec: first-run configuration flow for Tent

**Spec hub:** [docs/agents/specs/first-run-configuration-flow-for-tent/specs.md](docs/agents/specs/first-run-configuration-flow-for-tent/specs.md)

## Description

Issue #406 is an Epic for a first-run configuration flow for Tent. The backend (#415), the setup wizard (#416) and a follow-up fix (#419) are merged. This issue retires the spec by folding its durable content into the permanent docs.

This is the fold issue for the spec of #406. The spec hub is the path in this issue's `**Spec hub:**` pointer.

## What to do

Follow the fold step order in `spec-pipeline.md#fold` (arcanum docs):

1. Run the `spec_fold_check` preflight before editing anything. Do not proceed while it refuses.
2. Write each destination named in the hub's `## Fold map`, with its provenance footer ``> Folded from spec `<hub path>` by #411.``. Fold the final state, in present tense, never pasted verbatim.
3. Remove the spec topic directory and the hub's row from `docs/agents/specs.md`, last.
4. Run `spec_fold_check --verify`.

Never rewrite historical issues. A re-run with the same map changes nothing and never duplicates folded content or a footer.

## Scope

In scope:

- New `docs/agents/architecture/first-run-configuration.md`, holding both the backend and the frontend content (the Fold map stays as it is).
- A link to it from `docs/agents/architecture.md`.
- `frontend/` in `docs/agents/folder-structure.md`, and in `docs/agents/architecture/source-layout.md` together with the new backend classes and `source/source/static/setup/`.
- Ownership and commands for `frontend/`, which the spec assigns to the `frontend` agent but which #416 did not record: `.claude/agents/frontend.md` and `AGENTS.md`.

Out of scope:

- Code changes, including the wizard bug (#421).
- `DOCKERHUB_DESCRIPTION.md` and the harness docs, already updated by #419.
- Changing the hub's status or Fold map: `Ready` passes the preflight, and the fold removes both.

## Writing the new doc

One doc, split into backend and frontend sections, each ending with the provenance footer. Link to `request-lifecycle.md` for the bootstrap branch order and to the harness docs for end-to-end coverage instead of repeating them.

Keep: lock detection and backfill, the `.configured` marker, the `configuration.json` format and loader, the two endpoints and their error contract, the no-auth window warning, atomic write and concurrency (including the crash-mid-write case and how an operator reopens setup), when the wizard shows, its stack and location, the static rules, the screens, the single-call submission and the lock-race handling.

Drop: status, origin, references to the refining issues, rejected alternatives (such as YAML and executing `configure.php` to detect rules) and the Fold map.

Where the spec and the code disagree, write what the code does. Known differences, to be re-checked against the code:

- A failed status request shows an "Unable to reach Tent" alert, not an empty page.
- The review screen runs a warn-only, per-rule analysis of the rules, disables submit with zero rules and shows a `400` inline.
- Server-side validation only checks that each rule's handler has a `type` or `class`.
- The built wizard is served from `source/source/static/setup/`: built by a Docker stage in the production image and bind-mounted from `frontend/dist/` in development.
- The configuration directory must be writable by the user running Tent.
- Middlewares are written with the shape fixed by #421.

## Acceptance criteria

- `spec_fold_check` passes before the edits, and `spec_fold_check --verify` passes on the PR.
- `docs/agents/architecture/first-run-configuration.md` exists, carries its provenance footer and is linked from `architecture.md`.
- The other docs listed under Scope mention `frontend/`.
- No spec file and no `docs/agents/specs.md` row for the hub remain.
- Relative links in the edited docs resolve.

## Dependencies

Blocked by:

- #410, the implementation split of #406. Its sub-issues are merged, but it is still open with this spec pointer, so the preflight refuses (`open-pointers`) until it is closed.
- #421, so that the docs describe the fixed middleware shape.
