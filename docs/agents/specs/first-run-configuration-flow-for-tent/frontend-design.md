# Frontend design: first-run configuration flow

Outline for the frontend half of the first-run configuration epic (#406). Refined by the frontend-design enhancement issue (#409).

## When the wizard shows

One-line summary: shown automatically when the status-check endpoint reports Tent as unconfigured.

## Stack and location

One-line summary: built with the project's Vite/React stack, as a new production frontend for Tent itself — distinct from the `dev/frontend/` sample app used to test the proxy.

## Screens and flow

One-line summary: walks the operator through the initial configuration, holding all entered data client-side across the flow.

## Single-call submission

One-line summary: submits everything as one API call at the end, so no partial state is ever persisted server-side if the session is interrupted.

## Error handling for a lock race

One-line summary: a losing concurrent submission surfaces the backend's "already configured" error, rather than retrying or corrupting local state.
