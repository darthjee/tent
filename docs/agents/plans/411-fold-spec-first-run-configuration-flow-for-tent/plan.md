# Plan: Fold spec: first-run configuration flow for Tent

Issue: [411-fold-spec-first-run-configuration-flow-for-tent.md](../../issues/411-fold-spec-first-run-configuration-flow-for-tent.md)

## Overview
Fold the first-run configuration spec into a permanent architecture doc, record `frontend/` where the docs and agent definitions miss it, and remove the spec. Documentation only, carried out by the architect.

## Context
The backend (#415), the setup wizard (#416) and the fixes (#419, #421, #422) are all merged, and the `spec_fold_check` preflight passes.

Spec: [First-run configuration flow for Tent](docs/agents/specs/first-run-configuration-flow-for-tent/specs.md)
Spec revision: `sha256:6d0492b55be2ab2f891ebeaf895c3fe598696ccdcd50cecb6e78c5b293b1c024`
The spec wins on technical detail; the issue on scope.

## Implementation Steps

### Step 1 — Preflight and write the docs
Before editing, run `spec_fold_check.sh <repo_path> docs/agents/specs/first-run-configuration-flow-for-tent/specs.md 411` and stop if it refuses.

Write `docs/agents/architecture/first-run-configuration.md` with a backend section and a frontend section, each ending with:

> Folded from spec `docs/agents/specs/first-run-configuration-flow-for-tent/specs.md` by #411.

Follow the issue's "Writing the new doc" for what to keep, drop and link. Check every statement against the merged code (`index.php`, `ConfigurationLock`, `ConfigurationLoader`, `RuleBuildValidator`, the two setup request handlers, `frontend/`, `dockerfiles/tent/Dockerfile`, `docker-compose.yml`, `.circleci/config.yml`), and write what the code does where they differ. Name the CI jobs `frontend_test`, `frontend_checks` and `wizard_fixture_check`.

Then update the cross-references listed below.

Relies on: [backend-design.md](../../specs/first-run-configuration-flow-for-tent/backend-design.md), [frontend-design.md](../../specs/first-run-configuration-flow-for-tent/frontend-design.md)

### Step 2 — Remove the spec and verify
Delete `docs/agents/specs/first-run-configuration-flow-for-tent/` and its row in `docs/agents/specs.md`, keeping the "Active specs" table header. Run `spec_fold_check.sh <repo_path> --verify docs/agents/specs/first-run-configuration-flow-for-tent/specs.md 411` and check that the relative links in the edited docs resolve.

Relies on: [specs.md](../../specs/first-run-configuration-flow-for-tent/specs.md#fold-map)

## Files to Change
- `docs/agents/architecture/first-run-configuration.md` — new, the folded content.
- `docs/agents/architecture.md` — link to the new doc.
- `docs/agents/architecture/source-layout.md` — `frontend/`, `ConfigurationLock`, `ConfigurationLoader`, `RuleBuildValidator`, the setup handlers, `InvalidConfigurationException` and `source/source/static/setup/`.
- `docs/agents/folder-structure.md` — `frontend/` row.
- `.claude/agents/frontend.md` — add `frontend/` to the description, scope, commands and conventions.
- `.claude/agents/architect.md` — add `frontend/` to the `frontend` row of the specialist table.
- `AGENTS.md` — `frontend/` test, lint and build commands.
- `docs/agents/specs.md` — remove the spec's row.
- `docs/agents/specs/first-run-configuration-flow-for-tent/` — removed.

## Notes
- `frontend/` has no dedicated long-running service; `docker compose run --rm frontend_setup_build sh -c "npm ci && npm test"` (likewise `npm run lint`, `lint_fix`, `build`) reuses the build service. Run them once before documenting them.
- No CI job covers the files changed here.
