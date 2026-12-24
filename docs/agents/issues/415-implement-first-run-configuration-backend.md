# Issue: Implement first-run configuration: backend

**Spec hub:** [docs/agents/specs/first-run-configuration-flow-for-tent/specs.md](docs/agents/specs/first-run-configuration-flow-for-tent/specs.md)

## Description

Issue #406 is an Epic for a first-run configuration flow for Tent. This issue implements the backend half: how Tent detects whether it is already configured, how a fresh install's configuration is submitted and stored, the setup API surface, and its concurrency/access model.

This issue implements part of the spec for #410. The spec hub is the path in this issue's `**Spec hub:**` pointer. The hub is the technical source of truth: where it and this issue disagree on technical detail, the hub wins.

**Implements:** [backend-design.md](docs/agents/specs/first-run-configuration-flow-for-tent/backend-design.md)

## What to do

- Add `Tent\Service\ConfigurationLock`: on every request, check for the explicit lock marker `source/configuration/.configured` (authoritative by presence alone); if absent, fall back to checking whether `source/configuration/configure.php` exists and is non-empty (a pre-existing install) and, if so, backfill the lock marker automatically with `method: "backfill"`; otherwise the install is genuinely unconfigured.
- Add the declarative configuration format: new `source/configuration/configuration.json`, shaped as `{"rules": [...]}`, where each entry is exactly the params array `Tent\Configuration::buildRule()` already accepts. Add `Tent\Service\ConfigurationLoader::loadFromFile(string $path): void` — `json_decode` plus a loop calling `Configuration::buildRule()` per entry. Malformed JSON throws a new `Tent\Exceptions\InvalidConfigurationException`.
- Update `source/source/index.php`'s bootstrap to branch, in order: `configure.php` exists → `require_once` it (legacy, untouched); else `configuration.json` exists → load it via `ConfigurationLoader::loadFromFile()`; else unconfigured → register only the setup-only rules (the two API rules below; the wizard's static-asset rules are added by the frontend implementation issue).
- Add the two setup endpoints as ordinary `Tent\Models\Rule`s registered via `Configuration::buildRule()`'s `'class'` handler escape hatch, registered only in the unconfigured branch:
  - `GET /api/setup/status` — `Tent\RequestHandlers\SetupStatusRequestHandler`, recomputing `ConfigurationLock`'s state live (no caching), returning `200 {"configured": <bool>}`.
  - `POST /api/setup/configure` — `Tent\RequestHandlers\SetupConfigureRequestHandler`, validating and persisting the submitted configuration per the concurrency contract below. No authentication is required for either endpoint before the lock is claimed.
- Implement the atomic write/concurrency contract in `SetupConfigureRequestHandler`: validate the request body first (a malformed body returns `400 {"error": "invalid_configuration", ...}` without touching the lock); then attempt `fopen($lockMarkerPath, 'x')` — losing the race returns `409 {"error": "already_configured"}` without touching `configuration.json`; winning writes `configuration.json` via write-to-temp-then-`rename()`, and only after that succeeds, finalizes the lock marker's JSON body (`configuredAt`, `method: "setup-wizard"`) and returns success.
- Carry the `**Implements:**` links above to the hub sections this issue implements.

## Acceptance criteria

- `ConfigurationLock` correctly reports unconfigured, configured (via the lock marker), and configured-via-backfill, including writing the backfill marker exactly once.
- `configuration.json` round-trips through `ConfigurationLoader::loadFromFile()` into the same rules `Configuration::buildRule()` would register from an equivalent `configure.php`; malformed JSON throws `InvalidConfigurationException`.
- `index.php`'s bootstrap registers the right rule set for each of the three branches (legacy `configure.php`, `configuration.json`, unconfigured).
- `GET /api/setup/status` and `POST /api/setup/configure` behave per the access model, validation and concurrency contract above, including the `400`/`409` error contracts and the atomicity of the lock claim.
- PHPUnit unit tests cover the lock-detection/backfill logic and the new endpoints, mirroring `source/tests/unit` conventions; integration tests against a real container cover the atomic write/lock race behavior, per the project's convention of not mocking in integration tests.

## Decisions

Checked against the current codebase: `Configuration::buildRule()`, the `'class'` handler/middleware escape hatch in `RequestHandler::build()`/`handlerClass()`, `source/composer.json`'s single dependency (`monolog/monolog`, no YAML), `index.php`'s current unconditional `configure.php` check, the `lib/service/`/`lib/exceptions/` naming conventions, and the `tests/unit`/`tests/integration` layout already documented in `docs/agents/architecture/source-layout.md` (the latter not yet populated — this issue would be its first use) — all match the design in `backend-design.md` with no scope divergence. Scope boundaries, alternatives, edge cases, backward compatibility, and performance/security are already fully settled by the spec; nothing new to decide at this stage.

One confirmation worth recording: the validation contract already matches the "detect and report, don't auto-fix" preference — a malformed or conflicting submission gets a `400`/`409` error, never a silent correction.

## Dependencies

None beyond the spec hub being `Ready` (already true) — this is the first implementation issue of the split. The companion frontend implementation issue depends on the setup API this issue stands up.
