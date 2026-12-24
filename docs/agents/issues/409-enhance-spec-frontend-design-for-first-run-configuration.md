# Issue: Enhance spec: frontend design for first-run configuration

**Spec hub:** [docs/agents/specs/first-run-configuration-flow-for-tent/specs.md](docs/agents/specs/first-run-configuration-flow-for-tent/specs.md)

## Description

Issue #406 is an Epic for a first-run configuration flow for Tent. This issue refines the frontend half of that design: the setup wizard operators see when Tent has no configuration yet.

This issue refines the spec for #406. The spec hub is the path in this issue's `**Spec hub:**` pointer. Read the hub first; it is the source of truth.

## What to do

- Refine the `frontend-design.md` part, in place, in the hub's directory:

  - **When it shows**: the wizard is shown automatically whenever the backend reports Tent as unconfigured (via the status-check endpoint from the backend design); it never shows once configured.
  - **Stack**: built with the project's Vite/React frontend stack, consistent with how `dev/frontend/` is built — but as a new, separate production frontend for Tent itself, not an extension of the `dev/frontend/` sample app used to test the proxy.
  - **Flow**: the screens the wizard walks the operator through to produce the initial configuration, and how it submits that configuration as a single API call at the end, so an interrupted session (closed browser, dropped network) never leaves partial state server-side — the wizard simply reappears on the next visit.
  - **Error handling**: what the wizard shows if the submission is rejected because a concurrent request already locked the configuration first.

- Keep the hub's `## Fold map` in step with the changes: every part or section keeps a destination, or `drop`.
- If this is the enhancement that closes last, set the hub's `Status` to `Ready`. Leave it `Drafting` otherwise.

## Acceptance criteria

- `frontend-design.md` covers when the wizard shows, its stack and location, its screens/flow, its submission contract with the backend, and its handling of a lock-race error, and is consistent with the rest of the hub.
- The `## Fold map` still covers every part and section.
- The hub's `Status` is `Ready` only once the last enhancement has closed.

## Decisions

`frontend-design.md` is to be fleshed out from one-line stubs into a concrete, implementable design, grounded directly in the current `dev/frontend/` stack conventions and the already-settled `backend-design.md` (#408/PR #413):

- **When it shows**: on initial load, the wizard app issues a single `GET /api/setup/status` check via react-query (no polling/refetch after mount — see the lock-race edge case below) and renders the wizard only if `{"configured": false}`; otherwise it renders nothing (the route won't exist once configured anyway, since Tent only registers the setup-only rules while unconfigured).
- **Stack and location**: a new top-level `frontend/` directory, sibling to `dev/frontend/` and `source/`, mirroring `dev/frontend/`'s Vite + React 19 setup (react-bootstrap for UI, `@tanstack/react-query` for the status check and final submission) but with its own `package.json`/`vite.config.js` — a separate production app, not an extension of the sample app. No router dependency: the wizard is a short, linear multi-step flow driven by local component state, not routes. **Owning agent for the new `frontend/` folder**: the existing `frontend` specialist — its scope is the project's React/Vite/Jasmine stack, not literally limited to the `dev/frontend/` path, so it extends naturally to this new top-level directory rather than needing a new specialist or `architect`.
- **Serving the built assets — a gap surfaced here**: `backend-design.md` only describes two setup-only rules (the two API endpoints); something still has to serve the wizard's own HTML/JS bundle to the browser in the first place. Decision: a third setup-only rule, registered in the same unconfigured branch, using Tent's existing `'static'` handler type pointing at the built `frontend/dist/` directory, matched with a broad `begins_with "/"` matcher — registered *after* the two API rules so `/api/setup/*` still wins first-match. `backend-design.md`'s "two setup-only rules" phrasing should become "three" the next time that file is touched (implementation time, not this enhancement).
- **Screens and flow**: a repeatable "Add rule" step lets the operator build the `rules` array directly in the `configuration.json` shape — one or more rules, each with a handler (`proxy` host or `static` location) and one or more matchers (method/uri/match-type), plus optional middlewares picked from Tent's built-in types only (`FileCacheMiddleware`, `CacheStalenessMiddleware`, `CacheCleanupMiddleware`, `SetHeadersMiddleware`, `RenameHeaderMiddleware`, `SetPathMiddleware`, `FilterQueryParamsMiddleware`, `RedirectMiddleware`), each with its own small form. The generic `'class'` custom-middleware escape hatch is **not** exposed — an operator needing a custom middleware class finishes the wizard without it and adds it later by hand-editing `configuration.json`, exactly as today's manual workflow already allows.
- **Single-call submission**: all screens write into one in-memory state object shaped exactly like `{"rules": [...]}` — no `localStorage`/`sessionStorage` persistence, so a closed tab or refresh always restarts the wizard from screen one (matches "the wizard simply reappears" rather than resuming stale progress). A final review screen submits the whole object in one `POST /api/setup/configure` react-query mutation.
- **Error handling for a lock race**: both backend responses that mean "someone else won" are treated the same in the UI — the expected `409 {"error": "already_configured"}` from a true-concurrent submission, and a `404` (the setup routes have already been deregistered by the time this request's bootstrap ran, because the winning request completed first). Either one renders a terminal "Tent has already been configured" screen; no retry button, since retrying can't change the outcome.
- **Backward compatibility**: purely additive — no existing frontend (`dev/frontend/`) or proxy behavior changes; the new `frontend/` app and its setup-only rules exist only before the lock is claimed and disappear for good afterward.
- **Security**: no additional surface beyond what `backend-design.md` already describes (no-auth setup window, closed immediately on lock) — the wizard never stores credentials or secrets client-side beyond the in-memory session, and isn't reachable once configured.
- **Testing strategy**: Jasmine specs mirroring `dev/frontend/spec/`'s conventions — a `SetupClient` (fetch wrapper for the two endpoints) tested like `PersonClient`, and component specs covering the add-rule flow, the single-call submission, and both the 409 and 404 "already configured" branches.

No point in this issue's scope was left undecided — each followed from the epic's (#406) existing boundaries, the already-closed `backend-design.md`, and the current codebase's existing middleware/handler/matcher classes. The actual edit of `frontend-design.md` happens during implementation of this issue, not before.

## Dependencies

Blocked by the generation sub-issue of #406, which creates the spec hub this work refines.
