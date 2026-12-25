# CI jobs and release pipeline

Relies on the frontend investigation's finding that `prepare_source`'s `rm -rf dev` step does not yet account for the new top-level `frontend/` directory.

- In `.circleci/config.yml`, add `frontend_test`/`frontend_checks` jobs mirroring `dev_frontend_test`/`dev_frontend_checks` exactly, but with `prepare_dev_folder`'s `folder: frontend` instead of `dev/frontend` (or a new equivalent command/param if `prepare_dev_folder` is dev-specific — check its definition and either reuse or add a sibling for a non-`dev/` top-level folder).
- Fix `prepare_source`'s `rm -rf dev` step to also `rm -rf frontend` (or otherwise exclude it) before moving `source/*` to the checkout root, so the PHP-side jobs (`unit_test`, `checks`) never pick up the new top-level directory.
- Add both new jobs to the `require` lists the existing `dev_frontend_test`/`dev_frontend_checks` jobs are already part of (the overall workflow gate before `build-and-release-package`, and the branch-level verify gate — see the `requires: [...]` lists around line 295 and 386-392 of `.circleci/config.yml`).
- Confirm `release-digest`'s `make ci-push-digest-tent` (via [infra/01](01-docker-build-stage.md)'s Docker build-stage change) is sufficient to bake `frontend/dist/` into the release image with no separate CI step — the Node build happens *inside* the Docker build via the new `frontend-build` stage, so the CircleCI `release-digest` job needs no new step beyond what Step 1 already wires into `scripts/build_docker_image.sh`. Confirm this by tracing `release-digest`'s steps (`setup_buildx`, `docker_login`, `make ci-push-digest-tent ...`) — it only invokes `make`, so no direct CircleCI YAML change is needed here, just confirmation.

## Files to Change

- `.circleci/config.yml` — new `frontend_test`/`frontend_checks` jobs, fixed `prepare_source`, updated `requires` lists.
