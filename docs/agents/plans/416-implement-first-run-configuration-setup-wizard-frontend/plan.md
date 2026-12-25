# Plan: Implement first-run configuration: setup wizard frontend

Issue: [416-implement-first-run-configuration-setup-wizard-frontend.md](../../issues/416-implement-first-run-configuration-setup-wizard-frontend.md)

## Overview

Build the setup wizard: a brand-new top-level `frontend/` React/Vite app that walks an operator through Tent's first configuration, served by Tent itself only while unconfigured. The backend half (status/configure endpoints, lock handling) is already merged (#417). This plan covers three agents: `frontend` builds the wizard app itself, `tent` wires its two setup-only static serving rules into the PHP bootstrap, and `infra` builds `frontend/dist/` into both the dev Compose stack and the production Docker image, plus the CI jobs that test/lint the new app.

Spec: [First-run configuration flow for Tent](docs/agents/specs/first-run-configuration-flow-for-tent/specs.md)
Spec revision: `sha256:066c4f5d95e92ff1fda6a2a2171c1b72082b1b807f5537369b6a21ee3c4b86d7`
The spec wins on technical detail; the issue on scope.

## Agents involved

- [frontend](frontend.md)
- [tent](tent.md)
- [infra](infra.md)

## Shared contracts

**Backend API (already implemented, #417, unchanged by this plan)** — both only ever registered while unconfigured:
- `GET /api/setup/status` → `200 {"configured": <bool>}`.
- `POST /api/setup/configure`, body `{"rules": [...]}` → `200` on success; `400 {"error": "invalid_configuration", ...}` when the body itself is malformed (checked before the lock is touched); `409 {"error": "already_configured"}` on losing the lock race; `404` once a winning request has already deregistered the setup routes.

**Built asset layout and runtime path** — the contract between `frontend` (produces), `infra` (ships) and `tent` (serves):
- `frontend/` builds via `npm run build` to `frontend/dist/`: a root `index.html` plus a Vite-generated `assets/` subfolder (same layout `dev/frontend`'s Vite config already produces — no new Vite convention is introduced).
- At runtime, Tent reads that build from `source/source/static/setup/` (i.e. `__DIR__ . '/static/setup'` inside `source/source/index.php`, the same `__DIR__`-rooted pattern already used for `configurationDir`). This subdirectory sits inside the already-gitignored `source/source/static/` tree (see `.gitignore:5`), so it needs no new ignore entry.
  - In dev Compose, `infra` bind-mounts `./frontend/dist/` there, the same pattern already used for `./dev/frontend/dist/:/home/app/app/source/static/` (`docker-compose.yml`'s `base` anchor) — a different subpath, so the two never collide.
  - In the production image, `infra` adds a Docker build stage that runs `npm ci && npm run build` inside `frontend/` and copies its `dist/` output to `/var/www/html/static/setup/` in the final image (production `WORKDIR` is `/var/www/html`, matching `COPY source/ /var/www/html/` in `dockerfiles/tent/Dockerfile`).
- `tent` registers the two setup-only `static` rules against exactly that path (`'location' => __DIR__ . '/static/setup'`) and must not register them against any other path — see [tent.md](tent.md).

**CI reach of the new top-level folder** (`infra`, see [infra.md](infra.md)) — the existing `prepare_source` CircleCI command only `rm -rf dev` before moving `source/*` to the checkout root; it does not yet strip the new top-level `frontend/` directory, so PHP-side CI jobs would otherwise pick it up unintentionally.
