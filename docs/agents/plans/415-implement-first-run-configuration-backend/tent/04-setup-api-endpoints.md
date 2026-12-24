# Setup API endpoints and the concurrency contract

Add the two setup endpoints as ordinary `Tent\Models\Rule`s, registered via `Configuration::buildRule()` using the existing `'class'` handler escape hatch (`RequestHandler::build()`'s `handlerClass()` already supports `$params['class']` ahead of `$params['type']`), registered **only** in the unconfigured branch from Step 03 — so they can never collide with a proxied route once configured, and disappear entirely afterwards. No new routing layer, and no authentication before the lock is claimed (the same "first to arrive configures it" pattern as WordPress/Grafana's initial admin setup).

- **`GET /api/setup/status`** — `Tent\RequestHandlers\SetupStatusRequestHandler`. Recomputes `ConfigurationLock`'s state live on every call (no caching) and returns `200 {"configured": <bool>}`.
- **`POST /api/setup/configure`** — `Tent\RequestHandlers\SetupConfigureRequestHandler`. Implements the atomic write/concurrency contract:
  1. Validate the request body first, before touching the lock. A malformed body (missing/invalid fields) returns `400 {"error": "invalid_configuration", ...}` and never attempts to claim the lock.
  2. Attempt `fopen($lockMarkerPath, 'x')` (`O_CREAT|O_EXCL`) — atomic at the filesystem level, no `flock()` needed.
     - **Losing the race**: return `409 {"error": "already_configured"}` without touching `configuration.json` at all.
     - **Winning the race**: write `configuration.json` via write-to-temp-file-then-`rename()` (atomic replace), and only *after* that succeeds, finalize the lock marker file's JSON body (`configuredAt`/`method: "setup-wizard"`) and return success.

Both classes live alongside the existing handlers in `source/source/lib/request_handlers/`.

Relies on: [backend-design.md § Setup API endpoints](../../../specs/first-run-configuration-flow-for-tent/backend-design.md#setup-api-endpoints), [§ Access model](../../../specs/first-run-configuration-flow-for-tent/backend-design.md#access-model) and [§ Atomic write and concurrency](../../../specs/first-run-configuration-flow-for-tent/backend-design.md#atomic-write-and-concurrency).

## Files to Change

- `source/source/lib/request_handlers/SetupStatusRequestHandler.php` — new handler.
- `source/source/lib/request_handlers/SetupConfigureRequestHandler.php` — new handler implementing the validation/lock/write contract above.
