# Backend design: first-run configuration flow

Backend half of the first-run configuration epic (#406): how Tent detects whether it is already configured, how a fresh install's configuration is submitted and stored, the setup API surface, and its concurrency/access model. Refined by the backend-design enhancement issue (#408).

## Lock detection and backward-compat backfill

A new `Tent\Service\ConfigurationLock` decides, on every request, whether Tent is configured. It checks, in order:

1. **Explicit lock marker**: `source/configuration/.configured` exists. Its presence alone is authoritative — configured. The marker is a small JSON sentinel, kept for observability only (its content is never parsed to make the decision):

   ```json
   {"configuredAt": "2024-01-01T12:00:00+00:00", "method": "setup-wizard"}
   ```

   `method` is `"setup-wizard"` when written by a successful `POST /api/setup/configure`, or `"backfill"` when written by step 2 below.

2. **Backward-compat backfill**: the marker is absent, but `source/configuration/configure.php` exists and is non-empty (a pre-existing install from before this epic). Treat it as already configured, and write the lock marker automatically, once, with `method: "backfill"`. Checking "defines rules" by executing the file was rejected — existence plus non-emptiness is the simplest robust proxy, and avoids double-executing legacy PHP (`configure.php` is still require'd once, later, by `index.php`'s existing bootstrap).

3. **Neither found**: genuinely unconfigured.

A failed backfill write (e.g. a read-only configuration mount) never fails the request: the install is still treated as configured, the write is retried on the next request, and the failure is logged at `debug` level only.

## Path correctness

Detection, the lock marker, and the new configuration file all live in `source/configuration/`, the same directory `source/source/index.php` already derives its legacy config path from:

```php
$configFile = __DIR__ . '/configuration/configure.php';
```

`__DIR__` there is `source/source/`, so the directory is `source/source/configuration/`. `docker_volumes/configuration/` is only the local dev Compose bind-mount target for that same in-container path — never a path Tent itself reads or writes directly.

## Configuration storage format and loader

The setup endpoint never generates `configure.php` (executable PHP) from submitted data. It writes a safe declarative format instead: **JSON**, not YAML — `source/composer.json` requires only `monolog/monolog`, so adding a YAML dependency solely for this would be unjustified.

New file: `source/configuration/configuration.json`, shaped as:

```json
{"rules": [ { /* one entry per rule, see below */ } ]}
```

Each entry in `rules` is exactly the params array `Tent\Configuration::buildRule()` already accepts (the same shape used in `source/source/lib/Configuration.php`'s own examples — `handler`, `matchers`, `middlewares`, `name`, etc., including the existing `'class'` escape hatch for custom handler/middleware implementations). No new schema language is introduced.

New class `Tent\Service\ConfigurationLoader::loadFromFile(string $path): void` — a thin `json_decode` followed by a loop that calls `Configuration::buildRule()` once per entry in `rules`. Malformed JSON (fails to decode, or decodes to something other than `{"rules": [...]}`) throws a new `Tent\Exceptions\InvalidConfigurationException` (alongside the existing `Tent\Exceptions\InvalidFilePathException`/`FileNotFoundException` in `source/source/lib/exceptions/`).

`source/source/index.php`'s bootstrap, replacing its current unconditional `configure.php` check, first calls `ConfigurationLock::isConfigured()` (on every request, so that the backfill happens) and then branches in order:

1. `configure.php` exists → `require_once` it (legacy path, untouched).
2. Else `configuration.json` exists → load it via `ConfigurationLoader::loadFromFile()`.
3. Else, if the lock says unconfigured → register only the setup-only rules (no proxied routes): the two API rules below, plus the rules serving the wizard's static assets, described in [frontend-design.md](frontend-design.md).
4. Else (marker without configuration: `.configured` exists but neither configuration file does) → register no rule. Every request gets the normal `404`, the setup routes are not registered, and a warning is logged saying that deleting `.configured` reopens setup. Like the crash-mid-write case below, it is safe and needs an operator.

## Setup API endpoints

No new routing layer: the two setup endpoints are ordinary `Tent\Models\Rule`s, registered via `Configuration::buildRule()` using the existing `'class'` handler escape hatch (`RequestHandler::build()`'s `handlerClass()` already supports `$params['class']` ahead of `$params['type']`), and registered **only** in the unconfigured branch above — so they can never collide with a proxied route once configured, and disappear entirely afterwards.

- **`GET /api/setup/status`** — `Tent\RequestHandlers\SetupStatusRequestHandler`. Recomputes `ConfigurationLock`'s state live on every call (no caching) and returns `200 {"configured": <bool>}`.
- **`POST /api/setup/configure`** — `Tent\RequestHandlers\SetupConfigureRequestHandler`. Validates and persists the submitted configuration; see concurrency and error contract below. Both classes live alongside the existing handlers in `source/source/lib/request_handlers/`.

## Access model

Before the lock is claimed, both setup endpoints require no authentication — the same "first to arrive configures it" pattern used by WordPress's and Grafana's initial admin setup. The lock closes this window immediately once `POST /api/setup/configure` wins the race below: from that point the setup rules are no longer registered, so there is nothing left to authenticate against. Operators are responsible for not exposing an unconfigured instance to untrusted networks during the setup window; Tent itself adds no network-level protection for it.

## Atomic write and concurrency

The actual race decision point is claiming the lock marker, not the configuration write:

1. `SetupConfigureRequestHandler` validates the request body first, before touching the lock. A malformed body (missing/invalid fields) returns `400 {"error": "invalid_configuration", ...}` and never attempts to claim the lock. A well-formed body then has every rule (handler, middlewares and matchers) built by `Tent\Service\RuleBuildValidator`, without registering it. If any rule cannot be built, the response is the same `400` with `details: [{"rule": <zero-based index>, "message": <string>}]`, one entry per failing rule. Only `InvalidArgumentException` messages are exposed; see [issue #422](https://github.com/darthjee/tent/issues/422).
2. It then attempts `fopen($lockMarkerPath, 'x')` (`O_CREAT|O_EXCL`) — atomic at the filesystem level, no `flock()` needed.
   - **Losing the race** (the call fails because the file already exists): return `409 {"error": "already_configured"}` without touching `configuration.json` at all.
   - **Marker not writable** (the call fails and the marker does not exist): return `500 {"error": "configuration_not_writable"}`.
   - **Winning the race**: write `configuration.json` via write-to-temp-file-then-`rename()` (atomic replace), and only *after* that succeeds, finalize the lock marker file's JSON body (`configuredAt`/`method: "setup-wizard"`) and return success. If writing `configuration.json` fails, remove the claimed marker, so setup stays open for a retry, and return the same `500`. A failure to finalize the marker body afterwards still returns success, since the marker's presence alone is authoritative.

**Crash-mid-write edge case**: if the process dies after claiming the lock (the `.configured` file exists, even empty) but before finishing the `configuration.json` write, the install looks "configured" to `ConfigurationLock` but serves nothing useful until an operator manually deletes the marker to reopen setup. This is an accepted, documented failure mode — safe (never corrupted or partial `configuration.json`, since the write is atomic), not solved with two-phase commit, consistent with the epic's (#406) existing "no separate crash-recovery logic" stance.
