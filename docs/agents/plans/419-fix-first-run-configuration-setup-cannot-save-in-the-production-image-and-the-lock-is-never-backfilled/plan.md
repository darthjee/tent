# Plan: Fix first-run configuration: setup cannot save in the production image, and the lock is never backfilled

Issue: [419-fix-first-run-configuration-setup-cannot-save-in-the-production-image-and-the-lock-is-never-backfilled.md](../../issues/419-fix-first-run-configuration-setup-cannot-save-in-the-production-image-and-the-lock-is-never-backfilled.md)

## Overview
Make `configuration/` writable by `app` in the production image, report write failures distinctly from a lost race, and run `ConfigurationLock` on every request so existing installs are backfilled and setup stays closed once the marker exists. A harness service proves setup works against the built image.

Spec: [First-run configuration flow for Tent](docs/agents/specs/first-run-configuration-flow-for-tent/specs.md)
Spec revision: `sha256:066c4f5d95e92ff1fda6a2a2171c1b72082b1b807f5537369b6a21ee3c4b86d7`
The spec wins on technical detail; the issue on scope.

## Agents involved

- [tent](tent.md)
- [infra](infra.md)
- [harness](harness.md)

## Shared contracts

- `POST /api/setup/configure`: `200 {"configured": true}`; `400 {"error": "invalid_configuration"}`; `409 {"error": "already_configured"}` only when the marker exists; `500 {"error": "configuration_not_writable"}` on any write failure, leaving no marker.
- `GET /api/setup/status`: `200 {"configured": <bool>}` while unconfigured; `404` once configured (route not registered).
- Production image: `/var/www/html/configuration/` is owned by `app:app`; other code stays owned by `root`.
- Lock marker: `configuration/.configured`, JSON with `configuredAt` and `method` (`setup-wizard` or `backfill`).
