# Plan: Enhance spec: frontend design for first-run configuration

Issue: [409-enhance-spec-frontend-design-for-first-run-configuration.md](../../issues/409-enhance-spec-frontend-design-for-first-run-configuration.md)

## Overview

Rewrite `frontend-design.md`, in place in the first-run-configuration spec hub, from its one-line-per-section stubs into the concrete, implementable design already settled in the issue's `## Decisions` section: when the wizard shows, its stack/location (including the previously-missing static-asset-serving rule), its screens/flow and rule schema coverage, its single-call submission contract, and its handling of a lock-race error. Since the backend-design enhancement (#408) already closed, this is the hub's last open enhancement, so this plan also flips `specs.md`'s `Status` to `Ready`.

Spec: [First-run configuration flow for Tent](docs/agents/specs/first-run-configuration-flow-for-tent/specs.md)

Spec revision: `sha256:ffe2e1e3eb88e667f4ff6f0c5700a6353294b074628844c5524b309462ba07d3`

The spec wins on technical detail; the issue on scope.

This is a docs-only change under `docs/agents/specs/` and `docs/agents/architecture/` (via the hub's `Status`), in the architect's own scope (`docs/agents/`) — not `source/` or `dev/frontend/` — so it is implemented directly, with no specialist agent split.

## Implementation Steps

### Step 1 — Rewrite `frontend-design.md` with the settled design

Replace every one-line summary in `docs/agents/specs/first-run-configuration-flow-for-tent/frontend-design.md` with the concrete design already decided in issue #409's `## Decisions` section:

- **When it shows**: on initial load, the app issues a single `GET /api/setup/status` check via `@tanstack/react-query` (no polling/refetch after mount) and renders the wizard only if `{"configured": false}`; otherwise it renders nothing.
- **Stack and location**: a new top-level `frontend/` directory, sibling to `dev/frontend/` and `source/`, with its own `package.json`/`vite.config.js`, mirroring `dev/frontend/`'s Vite + React 19 + react-bootstrap + `@tanstack/react-query` setup but as a separate production app — no router dependency (short linear flow driven by local component state). Note the `frontend` specialist's scope extends to this new directory (same React/Vite/Jasmine stack, not literally limited to `dev/frontend/`).
- **Serving the built assets**: a third setup-only rule — alongside the two API rules `backend-design.md` already describes — using Tent's existing `'static'` handler type pointing at the built `frontend/dist/` directory, matched with a broad `begins_with "/"` matcher, registered *after* the two API rules so `/api/setup/*` still wins first-match. Also fix `backend-design.md`'s "two setup-only rules" phrasing to "three" (an in-scope correction to the other part file, needed for hub consistency — this issue's acceptance criteria requires `frontend-design.md` to be "consistent with the rest of the hub").
- **Screens and flow**: a repeatable "Add rule" step builds the `rules` array directly in the `configuration.json` shape — each rule has a handler (`proxy` host or `static` location), one or more matchers (method/uri/match-type), and optional middlewares picked from Tent's built-in types only (`FileCacheMiddleware`, `CacheStalenessMiddleware`, `CacheCleanupMiddleware`, `SetHeadersMiddleware`, `RenameHeaderMiddleware`, `SetPathMiddleware`, `FilterQueryParamsMiddleware`, `RedirectMiddleware`), each with its own small form. The generic `'class'` custom-middleware escape hatch is not exposed; an operator needing one finishes the wizard without it and adds it later by hand-editing `configuration.json`.
- **Single-call submission**: all screens write into one in-memory state object shaped exactly like `{"rules": [...]}` — no `localStorage`/`sessionStorage` persistence, so a closed tab or refresh always restarts the wizard from screen one. A final review screen submits the whole object in one `POST /api/setup/configure` react-query mutation.
- **Error handling for a lock race**: both a `409 {"error": "already_configured"}` (true-concurrent submission) and a `404` (the setup routes already deregistered because the winning request completed first) render the same terminal "Tent has already been configured" screen, with no retry button.
- **Testing strategy**: Jasmine specs mirroring `dev/frontend/spec/`'s conventions — a `SetupClient` fetch wrapper tested like `PersonClient`, plus component specs covering the add-rule flow, the single-call submission, and both the 409 and 404 "already configured" branches.

Relies on: issue #409's `## Decisions` section, which is the direct source for every detail above — this step is a transcription of already-settled decisions into the spec part file, not new design work.

### Step 2 — Fix the cross-reference in `backend-design.md` and flip the hub's `Status`

- In `docs/agents/specs/first-run-configuration-flow-for-tent/backend-design.md`'s "Setup API endpoints" section, change "two setup-only rules" to "three setup-only rules" and add one clause noting the third rule (the static-asset-serving rule) is described in `frontend-design.md`.
- Re-read `specs.md`'s `## Fold map` after Step 1: it already maps both `backend-design.md` and `frontend-design.md` to `docs/agents/architecture/first-run-configuration.md` — confirm, no edit needed.
- Set `specs.md`'s `Status` from `Drafting` to `Ready`: this is the hub's last enhancement (`backend-design.md`'s enhancement, #408, already closed), so no other enhancement issue remains open.

## Files to Change

- `docs/agents/specs/first-run-configuration-flow-for-tent/frontend-design.md` — rewritten per Step 1.
- `docs/agents/specs/first-run-configuration-flow-for-tent/backend-design.md` — small wording fix per Step 2 (two → three setup-only rules).
- `docs/agents/specs/first-run-configuration-flow-for-tent/specs.md` — `Status: Drafting` → `Status: Ready` per Step 2.

## Notes

- Docs-only change (spec parts + hub status under `docs/agents/specs/`); no PHP or JS source changes in this issue, so none of the project's CI jobs apply — omitted `## CI Checks` accordingly.
- The actual `frontend/` app (code, `package.json`, Vite config, components, Jasmine specs) and the Dockerfile/docker-compose wiring to build and serve it are out of scope for this issue — they belong to the later implementation-split sub-issues of #406, now that the hub's `Status` reaches `Ready`.
