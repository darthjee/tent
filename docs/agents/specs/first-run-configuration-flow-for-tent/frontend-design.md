# Frontend design: first-run configuration flow

Frontend half of the first-run configuration epic (#406). Refined by the frontend-design enhancement issue (#409).

## When the wizard shows

On initial load, the wizard app issues a single `GET /api/setup/status` request through `@tanstack/react-query`, with no polling or refetch after mount. It renders the wizard only when the response is `{"configured": false}`; otherwise it renders nothing. Once Tent is configured, the setup-only rules are no longer registered, so the wizard is never shown again.

## Stack and location

A new top-level `frontend/` directory, sibling to `dev/frontend/` and `source/`, with its own `package.json` and `vite.config.js`. It is a separate production application, not an extension of the `dev/frontend/` sample app used to test the proxy, but it mirrors that app's setup: Vite, React 19, react-bootstrap for the UI, and `@tanstack/react-query` for the status check and the final submission. There is no router dependency: the wizard is a short, linear flow driven by local component state.

The `frontend` specialist agent owns this directory too, since it is the same React/Vite/Jasmine stack.

## Serving the built assets

The wizard's own HTML and JavaScript bundle is served by Tent from the built `frontend/dist/` directory, using the existing `static` handler type. These rules are setup-only: they are registered in the same unconfigured branch as the two API rules described in [backend-design.md](backend-design.md), and *after* them, so `/api/setup/*` wins first-match.

Two static rules are needed, in this order:

1. `GET` with an `exact` matcher on `/`, using `Tent\Middlewares\SetPathMiddleware` with `path: /index.html`. `StaticFileHandler` resolves the request path to a file and has no directory index, so without this rule the root URL returns `404`.
2. `GET` with a `begins_with` matcher on `/`, serving every other asset of the bundle.

## Screens and flow

The operator builds the `rules` array directly in the `configuration.json` shape, through a repeatable "Add rule" step. Each rule has:

- **A handler**: `proxy` (with a `host`) or `static` (with a `location`).
- **One or more matchers**: method, URI and match type.
- **Optional middlewares**, picked from Tent's built-in types only, each with its own small form:
  - `FileCacheMiddleware`
  - `CacheStalenessMiddleware`
  - `CacheCleanupMiddleware`
  - `SetHeadersMiddleware`
  - `RenameHeaderMiddleware`
  - `SetPathMiddleware`
  - `FilterQueryParamsMiddleware`
  - `RedirectMiddleware`

The generic `class` escape hatch for custom handlers and middlewares is not exposed. An operator who needs a custom middleware class finishes the wizard without it and adds it later by editing `configuration.json` by hand.

A final review screen shows the resulting configuration and submits it.

## Single-call submission

All screens write into one in-memory state object shaped exactly like `{"rules": [...]}`. Nothing is persisted to `localStorage` or `sessionStorage`, so a closed tab or a refresh restarts the wizard from the first screen.

The review screen submits the whole object in one `POST /api/setup/configure`, as a react-query mutation. No partial state is ever stored server-side: if the session is interrupted before this call, the wizard simply appears again on the next visit.

The wizard never stores credentials or secrets client-side beyond this in-memory state, and adds no security surface beyond the no-auth setup window described in the backend design.

## Error handling for a lock race

Two responses to the submission mean that another request configured Tent first:

- `409 {"error": "already_configured"}`: both submissions were truly concurrent.
- `404`: the winning request completed first, so the setup routes are no longer registered.

Both render the same terminal "Tent has already been configured" screen. There is no retry button, since retrying cannot change the outcome.

## Testing strategy

Jasmine specs mirroring the conventions of `dev/frontend/spec/`:

- A `SetupClient` (fetch wrapper for the two setup endpoints), tested like `PersonClient`.
- Component specs covering the add-rule flow, the single-call submission, and both the `409` and `404` "already configured" branches.
