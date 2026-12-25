# tent Plan: Fix first-run configuration

Main plan: [plan.md](plan.md)

## Shared contracts

- `POST /api/setup/configure`: `200`, `400 invalid_configuration`, `409 already_configured` only when the marker exists, `500 {"error": "configuration_not_writable"}` on write failure with no marker left.
- Status and configure routes answer `404` once configured.

Spec: [First-run configuration flow for Tent](docs/agents/specs/first-run-configuration-flow-for-tent/specs.md)
Spec revision: `sha256:066c4f5d95e92ff1fda6a2a2171c1b72082b1b807f5537369b6a21ee3c4b86d7`
The spec wins on technical detail; the issue on scope.

## Implementation Steps

### Step 1 — Report write failures
In `SetupConfigureRequestHandler`:
- `fopen(..., 'x')` fails: `409` if `file_exists()` on the marker, else `500`.
- `FileUtils::writeAtomically()` (returns bool, never throws) fails for `configuration.json`: unlink the marker and answer `500`.
- Marker finalization failing after that stays `200`.

Unit tests: nonexistent configuration directory gives `500` (works when tests run as root); a directory at the `configuration.json` path gives `500` and leaves no marker.

Relies on: [backend-design.md](../../specs/first-run-configuration-flow-for-tent/backend-design.md#atomic-write-and-concurrency)

### Step 2 — Check the lock on every request
In `index.php`, call `(new ConfigurationLock($configurationDir))->isConfigured()` before the branches: `configure.php` exists, require it; else `configuration.json` exists, load it; else if not configured, register the setup rules; else register nothing and `Logger::warn()` that deleting `.configured` reopens setup. In `ConfigurationLock`, when the backfill write returns `false`, log at `debug` only; `isConfigured()` still returns `true`.

Integration tests (`SetupConfigurationTest`): a first request to a legacy install writes the marker with `method: "backfill"`; after removing `configure.php`, both setup routes answer `404`. Also cover an unwritable marker path not failing the request (unit level).

Update the docs: `backend-design.md` (`500` error, marker without configuration), `request-lifecycle.md` (lock check in the bootstrap), and `DOCKERHUB_DESCRIPTION.md` (mounted `configuration/` must be writable by UID 1000 for the wizard; delete `.configured` and the configuration file to run setup again).

Relies on: [backend-design.md](../../specs/first-run-configuration-flow-for-tent/backend-design.md#lock-detection-and-backward-compat-backfill)

## Files to Change
- `source/source/lib/request_handlers/SetupConfigureRequestHandler.php` — distinct write errors
- `source/source/index.php` — lock check and branches
- `source/source/lib/service/ConfigurationLock.php` — debug log on failed backfill
- `source/tests/unit/lib/request_handlers/SetupConfigureRequestHandlerTest.php`, `source/tests/unit/lib/service/ConfigurationLockTest.php`, `source/tests/integration/SetupConfigurationTest.php` — tests
- `docs/agents/specs/first-run-configuration-flow-for-tent/backend-design.md`, `docs/agents/architecture/request-lifecycle.md`, `DOCKERHUB_DESCRIPTION.md` — docs

## CI Checks
- `source`: `composer coverage` (CI job: `unit_test`), `composer lint` (CI job: `checks`), inside `docker compose run tent_tests`

## Notes
- Updating `backend-design.md` changes the spec revision; this is expected.
- The wizard needs no change.
