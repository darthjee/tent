# Tent Plan: Implement first-run configuration: setup wizard frontend

Main plan: [plan.md](plan.md)

## Shared contracts

Consumes the runtime path `infra` ships the wizard's built assets to: `source/source/static/setup/` (`__DIR__ . '/static/setup'`). Register the two static rules against exactly that path — see [plan.md](plan.md#shared-contracts) for the full contract between `frontend`, `infra` and `tent`.

Spec: [First-run configuration flow for Tent](docs/agents/specs/first-run-configuration-flow-for-tent/specs.md)
Spec revision: `sha256:066c4f5d95e92ff1fda6a2a2171c1b72082b1b807f5537369b6a21ee3c4b86d7`
The spec wins on technical detail; the issue on scope.

## Implementation Steps

### Step 1 — Register the two setup-only static rules

In `source/source/index.php`'s unconfigured `else` branch (currently lines 46–69), after the two existing `Configuration::buildRule()` calls for `/api/setup/status` and `/api/setup/configure`, add two more, mirroring the `StaticFileHandler` docblock's own "Serving index.html for root path" / "Serving static files from a folder" examples:

```php
Configuration::buildRule([
    'handler' => ['type' => 'static', 'location' => __DIR__ . '/static/setup'],
    'matchers' => [['method' => 'GET', 'uri' => '/', 'type' => 'exact']],
    'middlewares' => [['class' => SetPathMiddleware::class, 'path' => '/index.html']],
]);
Configuration::buildRule([
    'handler' => ['type' => 'static', 'location' => __DIR__ . '/static/setup'],
    'matchers' => [['method' => 'GET', 'uri' => '/', 'type' => 'begins_with']],
]);
```

Add the `use Tent\Middlewares\SetPathMiddleware;` import alongside the existing `use` statements at the top of the file. Registration order matters: these two rules must come *after* the two API rules, so `/api/setup/*` still wins first-match (frontend-design.md's requirement).

Relies on: [frontend-design.md § Serving the built assets](../../specs/first-run-configuration-flow-for-tent/frontend-design.md#serving-the-built-assets).

### Step 2 — Integration test coverage

Add a case to `source/tests/integration/SetupConfigurationTest.php` (alongside the existing `testUnconfiguredBootstrapRegistersOnlyTheSetupRoutes`) that:
- Writes a small fixture `index.html` (and one other asset, e.g. `assets/app.js`) into the throwaway server's `static/setup/` directory before `start()`.
- Asserts `GET /` returns the fixture `index.html`'s content, and `GET /assets/app.js` (or whatever fixture path) returns the other fixture's content.

This needs `TentIntegrationServer` (`source/tests/integration/Support/TentIntegrationServer.php`) to create `$this->appDir . '/static/setup'` in its constructor (it currently only creates `configuration/`), plus a small helper the test can use to write fixture files into it before `start()` — same pattern as `configurationDir()`/`configurationJsonPath()`.

Also re-run (no change expected, but confirm by reading) `testUnconfiguredBootstrapRegistersOnlyTheSetupRoutes`'s `GET /not-a-real-route` → `404` assertion: once the `begins_with` rule on `/` exists, that request now matches it (every path begins with `/`), but `StaticFileHandler` still answers `404` via `MissingResponse` when the file isn't found (`FileNotFoundException` path in `StaticFileHandler::processsRequest()`) — same status, different code path. No code change needed here, just confirm the assertion still holds once Step 1 lands.

## Files to Change

- `source/source/index.php` — add the two static rules and the `SetPathMiddleware` import.
- `source/tests/integration/SetupConfigurationTest.php` — new test case for the static rules.
- `source/tests/integration/Support/TentIntegrationServer.php` — create `static/setup/` in the throwaway app dir; add a fixture-writing helper.

## CI Checks

- `source`: `docker compose run --rm tent_tests composer tests` (CI job: `unit_test`, `checks` runs `composer lint`).

## Notes

- The exact runtime path (`source/source/static/setup/`) is new ground: neither `backend-design.md` nor `frontend-design.md` says where the built wizard assets physically live in the running container — only that a `static` rule serves `frontend/dist/`. This plan fills that gap; `infra.md` ships to the same path.
