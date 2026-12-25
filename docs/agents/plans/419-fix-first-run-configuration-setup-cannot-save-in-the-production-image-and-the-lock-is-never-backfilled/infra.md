# infra Plan: Fix first-run configuration

Main plan: [plan.md](plan.md)

## Shared contracts

- Produce: `/var/www/html/configuration/` owned by `app:app` in the production image; other code stays owned by `root`.

Spec: [First-run configuration flow for Tent](docs/agents/specs/first-run-configuration-flow-for-tent/specs.md)
Spec revision: `sha256:066c4f5d95e92ff1fda6a2a2171c1b72082b1b807f5537369b6a21ee3c4b86d7`
The spec wins on technical detail; the issue on scope.

## Implementation Steps

### Step 1 — Make the configuration directory writable
In `dockerfiles/tent/Dockerfile`, after `COPY source/`, switch to `USER root`, `RUN chown app:app /var/www/html/configuration` (not recursive on the whole tree), and switch back to `USER app`. Do not rely on `COPY --chown` for the existing directory. Verify the ownership in the built image.

Relies on: [backend-design.md](../../specs/first-run-configuration-flow-for-tent/backend-design.md#path-correctness)

### Step 2 — Ignore generated files
Add to `.gitignore`: `.configured` under `docker_volumes/configuration/`, `harness/configuration/` and `source/source/configuration/`, plus `configuration.json` in the last one.

## Files to Change
- `dockerfiles/tent/Dockerfile` — directory ownership
- `.gitignore` — generated files

## CI Checks
- `dockerfiles`: `make ci-verify-tent ARCH=<host arch>` (CI jobs: `verify-tent-linux`, `verify-tent-macos`)
