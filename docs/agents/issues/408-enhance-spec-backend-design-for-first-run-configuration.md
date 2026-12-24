# Issue: Enhance spec: backend design for first-run configuration

**Spec hub:** [docs/agents/specs/first-run-configuration-flow-for-tent/specs.md](docs/agents/specs/first-run-configuration-flow-for-tent/specs.md)

## Description

Issue #406 is an Epic for a first-run configuration flow for Tent. This issue refines the backend half of that design: how Tent detects whether it's already configured, how the initial configuration is stored, the setup API surface, and its concurrency/access model.

This issue refines the spec for #406. The spec hub is the path in this issue's `**Spec hub:**` pointer. Read the hub first; it is the source of truth.

## What to do

- Refine the `backend-design.md` part, in place, in the hub's directory:

  - **Lock detection & backward-compat backfill**: an explicit lock marker (sentinel file) next to the configuration directory is authoritative. If absent, fall back to checking whether `source/configuration/configure.php` already defines rules (a pre-existing install from before this epic) — treat that as already configured and write the lock marker automatically (one-time, no manual migration step). If neither is found, the install is genuinely unconfigured.
  - **Path correctness**: detection and the lock marker key off the in-container path the app already reads from (`source/source/index.php`: `$configFile = __DIR__ . '/configuration/configure.php'`), not any Docker-volume assumption — `docker_volumes/configuration/` is only the local dev bind-mount target.
  - **Configuration storage format**: the setup endpoint does not generate `configure.php` (executable PHP) from submitted data. It writes a safe declarative format (e.g. JSON/YAML) describing the rules; a loader turns that into the equivalent `Configuration::add(...)` calls at request time. Pre-existing installs keep using their existing `configure.php` untouched.
  - **Setup API endpoints**: submit the initial configuration, and check whether Tent is already configured.
  - **Access model**: before lock, the setup endpoints require no authentication — the same "first to arrive configures it" pattern as WordPress/Grafana's initial admin setup. The lock closes the window immediately once setup completes.
  - **Concurrency**: the configuration write and the lock-marker write are atomic (write-to-temp-then-rename) and mutually exclusive, so only the first of two racing submissions succeeds; a losing submission gets an "already configured" error, never a corrupted or partial config.

- Keep the hub's `## Fold map` in step with the changes: every part or section keeps a destination, or `drop`.
- If this is the enhancement that closes last, set the hub's `Status` to `Ready`. Leave it `Drafting` otherwise.

## Acceptance criteria

- `backend-design.md` covers lock detection/backfill, path correctness, the storage format and loader, the setup API endpoints, the access model, and concurrency handling, and is consistent with the rest of the hub.
- The `## Fold map` still covers every part and section.
- The hub's `Status` is `Ready` only once the last enhancement has closed.

## Decisions

`backend-design.md` is to be fleshed out from one-line stubs into a concrete, implementable design. Every open point was resolved directly against the codebase (no new dependency, no new routing mechanism) rather than left open for the implementer to improvise:

- **Lock marker**: `source/configuration/.configured`, a small JSON sentinel (`configuredAt`, `method: "setup-wizard"|"backfill"`) for observability; its *presence* alone is authoritative, its content isn't parsed for the decision itself.
- **Backfill check**: `configure.php` exists and is non-empty → treated as a pre-existing configured install, marker backfilled automatically. (Checking "defines rules" by executing the file twice was rejected — existence + non-emptiness is the simplest robust proxy without double-executing legacy PHP.)
- **Storage format**: JSON, not YAML — `source/composer.json` has no YAML dependency (only `monolog/monolog`), and adding one solely for this would be unjustified. New file `source/configuration/configuration.json`, shaped as `{"rules": [...]}` where each entry is exactly the params array `Configuration::buildRule()` already accepts — no new schema language.
- **Loader**: new `Tent\Service\ConfigurationLoader::loadFromFile()`, a thin `json_decode` + loop over `Configuration::buildRule()`. `index.php`'s bootstrap branches: `configure.php` exists → require it (legacy, untouched) → else `configuration.json` exists → load it → else unconfigured.
- **Setup API endpoints**: no new routing layer needed. `GET /api/setup/status` and `POST /api/setup/configure` are just two more `Rule`s, registered via `Configuration::buildRule()` with `'class' => 'Tent\\RequestHandlers\\Setup...RequestHandler'` (the same custom-class escape hatch already used for middlewares) — and only in the unconfigured branch, so they can never collide with a proxied route once configured.
- **Concurrency primitive**: `fopen($lockMarkerPath, 'x')` (`O_CREAT|O_EXCL`) is the actual race decision point — atomic, no `flock()` needed. Losing the race never touches `configuration.json`. Winning writes `configuration.json` via temp-file + `rename()` *before* finalizing the lock marker's content.
- **Crash-mid-write edge case**: if the process dies after claiming the lock but before finishing the config write, the install looks "configured" but serves nothing (safe, not corrupted) until an operator deletes the marker to reopen setup. Accepted and documented rather than solved with two-phase commit, consistent with the epic's existing "no separate crash-recovery logic" stance.
- **Error contract**: `409 {"error": "already_configured"}` on a lost lock race; `400 {"error": "invalid_configuration", ...}` on a malformed body (checked before the lock is claimed).

No point in this issue's scope was left undecided — each followed directly from the epic's (#406) existing decisions plus what the current codebase already supports (`Configuration::buildRule`, the `'class'` handler escape hatch, no YAML dependency). The actual edit of `backend-design.md` happens during implementation of this issue, not before.

## Dependencies

Blocked by the generation sub-issue of #406, which creates the spec hub this work refines.
