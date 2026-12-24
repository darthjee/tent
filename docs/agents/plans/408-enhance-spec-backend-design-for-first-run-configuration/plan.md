# Plan: Enhance spec: backend design for first-run configuration

Issue: [408-enhance-spec-backend-design-for-first-run-configuration.md](../../issues/408-enhance-spec-backend-design-for-first-run-configuration.md)

## Overview

Rewrite `backend-design.md`, in place in the first-run-configuration spec hub, from its one-line-per-section stubs into the concrete, implementable design already settled in the issue's `## Decisions` section: lock detection/backfill, the JSON storage format and loader, the two setup API endpoints, the no-auth access model, and the atomic-write/concurrency mechanism.

Spec: [First-run configuration flow for Tent](docs/agents/specs/first-run-configuration-flow-for-tent/specs.md)

Spec revision: `sha256:8e49569fcb6e8775869c9bad8d07a4f6bfc73260bad22f2b9fc4f344b67557cc`

The spec wins on technical detail; the issue on scope.

This is a docs-only change under `docs/agents/specs/`, in the architect's own scope (`docs/agents/`) — not `source/`, so it is implemented directly, with no specialist agent split.

## Implementation Steps

### Step 1 — Rewrite `backend-design.md` with the settled design

Replace every one-line summary in `docs/agents/specs/first-run-configuration-flow-for-tent/backend-design.md` with the concrete design already decided in issue #408's `## Decisions` section:

- **Lock detection and backward-compat backfill**: `Tent\Service\ConfigurationLock` checks, in order, (1) the explicit lock marker `source/configuration/.configured` (a JSON sentinel with `configuredAt`/`method`, presence alone is authoritative), (2) falling back to `configure.php` existing and non-empty → treated as a pre-existing configured install, backfilling the marker automatically, one-time; otherwise genuinely unconfigured.
- **Path correctness**: detection, the marker, and the new config file all live in `source/configuration/`, the same directory `index.php` already derives via `__DIR__ . '/configuration/'` — restate that `docker_volumes/configuration/` is only the local dev bind-mount target for that same path.
- **Configuration storage format and loader**: JSON (not YAML — no YAML dependency exists in `source/composer.json`, which only requires `monolog/monolog`), stored at `source/configuration/configuration.json` shaped as `{"rules": [...]}` where each entry is exactly the params array `Configuration::buildRule()` already accepts. New `Tent\Service\ConfigurationLoader::loadFromFile()` does a thin `json_decode` + loop over `Configuration::buildRule()`; malformed JSON throws a new `Tent\Exceptions\InvalidConfigurationException`. `index.php`'s bootstrap: `configure.php` exists → require it (legacy, untouched) → else `configuration.json` exists → load it via the loader → else unconfigured (register the setup-only rules below).
- **Setup API endpoints**: no new routing layer — `GET /api/setup/status` (`Tent\RequestHandlers\SetupStatusRequestHandler`, returns `200 {"configured": <bool>}` recomputed live) and `POST /api/setup/configure` (`Tent\RequestHandlers\SetupConfigureRequestHandler`) are registered as ordinary `Rule`s via `Configuration::buildRule()` with the existing `'class' => '...'` handler escape hatch, only in the unconfigured branch, so they're never present once configured.
- **Access model**: no authentication before lock — restate the epic's "first to arrive configures it" pattern and that operators are responsible for not exposing an unconfigured instance.
- **Atomic write and concurrency**: `fopen($lockMarkerPath, 'x')` (`O_CREAT|O_EXCL`) is the actual race decision point. Losing it → `409 {"error": "already_configured"}` without touching `configuration.json`. Winning it → write `configuration.json` via temp-file + `rename()`, *then* finalize the lock marker's JSON body. Document the crash-mid-write edge case (lock claimed, config write unfinished → looks configured but serves nothing until an operator deletes the marker) as an accepted, documented failure mode rather than solved with two-phase commit. Malformed request bodies → `400 {"error": "invalid_configuration", ...}`, checked before the lock is claimed.

Relies on: the issue's `## Decisions` section, which is the direct source for every detail above — this step is a transcription of already-settled decisions into the spec part file, not new design work.

### Step 2 — Confirm the hub needs no other change

Re-read `specs.md`'s `## Fold map` and `Status` after Step 1: both already cover `backend-design.md` correctly (`Fold map` already maps it to `docs/agents/architecture/first-run-configuration.md`; `Status` stays `Drafting` since the frontend-design enhancement, issue #409, is still open) — confirm, make no edit.

## Files to Change

- `docs/agents/specs/first-run-configuration-flow-for-tent/backend-design.md` — rewritten per Step 1.

## Notes

- Docs-only change (a spec part under `docs/agents/specs/`); no PHP source changes in this issue, so none of `source/`'s CI jobs (`composer lint`, `composer coverage`) apply — omitted `## CI Checks` accordingly.
- The actual PHP implementation (`ConfigurationLock`, `ConfigurationLoader`, the two new `RequestHandler`s, `index.php`'s bootstrap branch) is out of scope for this issue — it belongs to the later implementation-split sub-issues of #406, once the hub's `Status` reaches `Ready`.
