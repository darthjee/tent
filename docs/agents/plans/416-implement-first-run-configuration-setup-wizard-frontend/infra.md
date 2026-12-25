# Infra Plan: Implement first-run configuration: setup wizard frontend

Main plan: [plan.md](plan.md)

## Shared contracts

Ships `frontend/`'s build (`frontend/dist/`, produced by `frontend`) to the runtime path `tent` serves from: `source/source/static/setup/` in dev, `/var/www/html/static/setup/` in the production image. See [plan.md](plan.md#shared-contracts) for the full contract between `frontend`, `infra` and `tent`.

Spec: [First-run configuration flow for Tent](docs/agents/specs/first-run-configuration-flow-for-tent/specs.md)
Spec revision: `sha256:066c4f5d95e92ff1fda6a2a2171c1b72082b1b807f5537369b6a21ee3c4b86d7`
The spec wins on technical detail; the issue on scope.

## Steps

- [01 — Production Docker build stage](infra/01-docker-build-stage.md)
- [02 — Dev Compose wiring](infra/02-dev-compose-wiring.md)
- [03 — CI jobs and release pipeline](infra/03-ci-jobs-and-release-pipeline.md)

## Notes

- None of this is covered by either spec part (`backend-design.md`/`frontend-design.md`): both describe the wizard assuming `frontend/dist/` already exists at the runtime path a `static` rule points to, without saying how it gets built or shipped. Confirmed by direct investigation: there is currently **no** production build step wiring any frontend `dist/` into the proxy image (`dockerfiles/tent/Dockerfile` only does `COPY source/ /var/www/html/`), and the existing `./dev/frontend/dist/:/home/app/app/source/static/` dev Compose bind-mount is unrelated test-fixture wiring, not a pattern for shipping a live feature's assets. This plan's three steps fill that gap.
- The production `tent` image's Docker build context is `source/` (`scripts/build_docker_image.sh`'s `image_config()`, `CONTEXT="source"`), not the repo root — `frontend/` sits outside that context, so Step 1 needs an extra named build context, the same mechanism already used for `tent-assets=dockerfiles/tent`.
