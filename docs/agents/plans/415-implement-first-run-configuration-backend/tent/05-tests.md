# Tests

Add PHPUnit coverage for every piece added in Steps 01–04, mirroring `source/tests/unit`'s existing conventions (one test class per source class, same relative path under `tests/unit/lib/...`), plus the project's integration-test convention of exercising real behavior against a running container rather than mocking.

Unit coverage:

- `ConfigurationLock`: unconfigured, configured (via marker), configured-via-backfill (including that the backfill marker is written exactly once).
- `ConfigurationLoader::loadFromFile()`: valid `{"rules": [...]}` round-trips into the same rules `Configuration::buildRule()` would register; malformed JSON throws `InvalidConfigurationException`.
- `SetupStatusRequestHandler`: reflects `ConfigurationLock`'s live state on every call.
- `SetupConfigureRequestHandler`: the `400` validation-first contract, and the `409` lock-loss contract (lock claim mocked/stubbed as appropriate for a unit test).

Integration coverage (real container, no mocking):

- The atomic write/lock race: two concurrent `POST /api/setup/configure` requests — exactly one succeeds and writes `configuration.json` plus the lock marker; the other gets `409` with `configuration.json` untouched.
- `index.php`'s three-way bootstrap branch end-to-end: legacy `configure.php`, `configuration.json`, and the unconfigured setup-only routes.

Relies on: [backend-design.md § Atomic write and concurrency](../../../specs/first-run-configuration-flow-for-tent/backend-design.md#atomic-write-and-concurrency).

## Files to Change

- `source/tests/unit/lib/service/ConfigurationLockTest.php` — new.
- `source/tests/unit/lib/service/ConfigurationLoaderTest.php` — new.
- `source/tests/unit/lib/exceptions/InvalidConfigurationExceptionTest.php` — new, mirroring the existing exception tests' shape.
- `source/tests/unit/lib/request_handlers/SetupStatusRequestHandlerTest.php` — new.
- `source/tests/unit/lib/request_handlers/SetupConfigureRequestHandlerTest.php` — new.
- `source/tests/integration/SetupConfigurationTest.php` (or split further if it grows large) — new; this is the first file under `source/tests/integration/`, a folder `docs/agents/architecture/source-layout.md` already documents but that does not exist on disk yet.
