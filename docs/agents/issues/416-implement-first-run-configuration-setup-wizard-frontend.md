# Issue: Implement first-run configuration: setup wizard frontend

**Spec hub:** [docs/agents/specs/first-run-configuration-flow-for-tent/specs.md](docs/agents/specs/first-run-configuration-flow-for-tent/specs.md)

## Description

Issue #406 is an Epic for a first-run configuration flow for Tent. This issue implements the frontend half: the setup wizard that walks an operator through Tent's initial configuration, shown automatically on first run.

This issue implements part of the spec for #410. The spec hub is the path in this issue's `**Spec hub:**` pointer. The hub is the technical source of truth: where it and this issue disagree on technical detail, the hub wins.

**Implements:** [frontend-design.md](docs/agents/specs/first-run-configuration-flow-for-tent/frontend-design.md)

**Dependencies:** blocked by the companion backend implementation issue ("Implement first-run configuration: backend", #417) — the wizard's status check and final submission call its live `GET /api/setup/status` and `POST /api/setup/configure` endpoints. That backend issue has already been merged.

## Problem

Today, a fresh Tent install has no guided way to produce its first `configuration.json`/`configure.php` — an operator must hand-write the proxy's rule configuration before Tent serves anything useful. There's no UI that walks through building `proxy`/`static` rules, matchers and the built-in middlewares, and no safeguard against a malformed hand-edited file.

## Expected Behavior

- On first load, the wizard checks `GET /api/setup/status` once (no polling) and shows itself only when `{"configured": false}`; it renders nothing once Tent is configured, since the setup-only rules are no longer registered at that point.
- The root `/` and every other `frontend/dist/` asset are served correctly through the two setup-only static rules, and only in the unconfigured branch.
- The operator can build an arbitrary `{"rules": [...]}` configuration through a repeatable "Add rule" step, using only `proxy`/`static` handlers and the eight built-in middlewares — no `class` escape hatch exposed.
- A closed tab or refresh mid-wizard restarts the flow from the first screen, with nothing persisted client-side or partially submitted server-side.
- Submitting with zero rules is blocked client-side; a backend `400 invalid_configuration` response is shown inline with the wizard state intact, so the operator can go back, fix the offending rule, and resubmit.
- Losing the setup race (`409 already_configured` or `404`, once another request has already won) shows the same terminal "Tent has already been configured" screen, with no retry affordance.
- The review screen's structural analysis pass flags, but never auto-fixes, obviously missing/malformed fields on each rule in isolation.

## Solution

**Stack and location**

Create a new top-level `frontend/` directory, sibling to `dev/frontend/` and `source/`, with its own `package.json` and `vite.config.js`: Vite, React 19, react-bootstrap, `@tanstack/react-query`, no router — a short linear flow driven by local component state. Owned by the `frontend` specialist agent.

**Status check and serving**

- On initial load, issue a single `GET /api/setup/status` request via react-query, with no polling or refetch after mount; render the wizard only when the response is `{"configured": false}`, otherwise render nothing.
- Add the two setup-only `static` rules serving `frontend/dist/`, registered in the same unconfigured branch as the API rules and after them, in this order: an `exact` matcher on `/` with `SetPathMiddleware` (`path: /index.html`), then a `begins_with` matcher on `/` for every other asset.

**Wizard screens**

Build a repeatable "Add rule" step where the operator builds the `rules` array directly in the `configuration.json` shape — a handler (`proxy`+`host` or `static`+`location`), one or more matchers (method, URI, match type), and optional middlewares from Tent's built-in types only (`FileCacheMiddleware`, `CacheStalenessMiddleware`, `CacheCleanupMiddleware`, `SetHeadersMiddleware`, `RenameHeaderMiddleware`, `SetPathMiddleware`, `FilterQueryParamsMiddleware`, `RedirectMiddleware`). Do not expose the generic `class` escape hatch. A final review screen shows the resulting configuration and submits it.

**State and submission**

Hold all screens' state in one in-memory object shaped exactly like `{"rules": [...]}`; persist nothing to `localStorage`/`sessionStorage`. The review screen submits the whole object in one `POST /api/setup/configure` react-query mutation.

**Lock-race handling**

Both `409 {"error": "already_configured"}` and `404` render the same terminal "Tent has already been configured" screen, with no retry button.

**Client-side analysis pass (not a fixer)**

Before enabling submission, the review screen runs a lightweight structural check over the in-memory `{"rules": [...]}` state (missing required field for the selected handler/matcher/middleware type, obviously malformed values) and lists what it finds as plain warnings next to the affected rule. The wizard never auto-corrects or auto-reorders anything it finds — flagging problems is the extent of this tool for now; the operator always fixes them by going back to the relevant step.

Scoped shallow and per-rule for this issue: each rule is checked in isolation. Cross-rule conflict detection (e.g. an earlier catch-all matcher making a later rule unreachable) is explicitly out of scope — it would require re-implementing a subset of the backend's matcher-resolution/ordering logic on the frontend, and is left for a future issue if it proves needed in practice.

**Other edge cases**

- `GET /api/setup/status` itself failing (network error, or any response other than the documented shape) renders a minimal inline error ("Unable to reach Tent") with no automatic retry; the operator reloads once the service is reachable.
- Submitting with zero rules is blocked client-side (submit disabled); the backend's own `400 invalid_configuration` validation remains the source of truth.
- A `400 invalid_configuration` response from the backend shows inline on the review screen, keeping wizard state intact, rather than the terminal "already configured" screen.

**Client**

Add a `SetupClient` fetch wrapper for the two setup endpoints, tested like the sample app's `PersonClient`.

**Scope boundaries**

In scope: the wizard screens, `SetupClient`, the two setup-only static rules, and the Jasmine specs covering them, including the client-side analysis pass above.

Out of scope: the backend half (implemented separately, already merged as #417); a raw-JSON or `class` escape hatch; editing an *existing* configuration after setup completes (the wizard only ever runs once); i18n/l10n and a dedicated accessibility audit beyond what react-bootstrap provides by default.

**Alternatives considered**

- Raw JSON editor instead of a guided form — rejected: hiding the `class` escape hatch and the full JSON shape behind typed per-handler/per-middleware forms means a stray typo in hand-written JSON can't brick first-run setup.
- Extending `dev/frontend/` instead of a new top-level `frontend/` — rejected: `dev/frontend/` is a test client for the proxy; the wizard is a production artifact Tent itself serves. Kept as siblings (`frontend/`, `dev/frontend/`, `source/`) despite sharing the same stack and owner.
- A router-driven multi-page flow — rejected in favor of local component state: the flow is short and linear, and a refresh restarting it is by design.

**Backward compatibility**

None of substance: the wizard and its two static rules only ever exist in the unconfigured branch, so there's no prior behavior to preserve once Tent is configured. No existing `dev/frontend/` or `source/` behavior changes.

**Testing strategy**

Jasmine specs mirroring `dev/frontend/spec/` conventions:

- `SetupClient`, tested like `PersonClient`.
- Component specs covering the add-rule flow, the single-call submission, and both the `409` and `404` "already configured" branches.
- The analysis pass: one case per structural problem it's meant to catch, confirming it lists a warning without mutating state.
- The `400 invalid_configuration` branch: confirms the wizard shows the backend's message and preserves in-progress state.
- The zero-rules guard (submit disabled) and the `GET /api/setup/status` network-failure branch.

**Performance & security**

No new security surface beyond what's already documented in the backend design (the no-auth setup window): the analysis pass is purely client-side and read-only over in-memory state, and the wizard still never persists anything to `localStorage`/`sessionStorage` or sends more than the final `{"rules": [...]}` payload. Performance is unaffected — the added check is a cheap synchronous pass over a small in-memory array, run only on the review screen.

Carry the `**Implements:**` link above to the hub sections this issue implements.

## Benefits

- Operators get a safe, guided path to Tent's first configuration without hand-writing `configure.php` or `configuration.json`.
- Removes the raw `class`/PHP escape hatch from the first-run path, so a typo can't leave a fresh install broken before it ever serves traffic.
- Surfaces configuration problems to the operator immediately (via the analysis pass) instead of failing opaquely at the backend.
