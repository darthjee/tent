# Wire the helper into every entry point and parameterize host ports

Export `COMPOSE_PROJECT_NAME` (via `scripts/compose_project_name.sh` from step 01) in every committed entry point that invokes `docker compose` or `make`, so running any of them from two different checkouts never collides — zero developer action needed for the scenario that was actually reported (running `.claude/scripts/check_tent.sh` from two checkouts at once).

In the `Makefile`, export it once near the top so it applies to every target that shells out to `docker compose` (`tests`, `dev`, `dev-api`, `dev-up`) — e.g. `export COMPOSE_PROJECT_NAME := $(shell ./scripts/compose_project_name.sh)`, or the nearest Make-correct equivalent. In each of the four affected `.claude/scripts/check_*.sh` scripts, add `export COMPOSE_PROJECT_NAME="$(./scripts/compose_project_name.sh)"` before their existing `docker compose run` lines. `.claude/scripts/check_harness.sh` (calls `make harness`, not `docker compose` against these services) and `.claude/scripts/check_infra.sh` (calls `make build`, an image build, not compose) need no change.

Also parameterize `docker-compose.ports.yml`'s host-side ports with env-var overrides defaulting to today's values, so `make dev-up`/`make dev-api` can also run from two checkouts concurrently on different host ports: `TENT_APP_PORT` (default `8080`), `API_DEV_PORT` (default `8040`), `FRONTEND_DEV_PORT` (default `8030`), `API_DEV_PHPMYADMIN_PORT` (default `8050`), `TENT_HTTPBIN_PORT` (default `3060`).

## Files to Change

- `Makefile` — export `COMPOSE_PROJECT_NAME`, computed via `scripts/compose_project_name.sh`, so it's in effect for every target.
- `.claude/scripts/check_tent.sh` — export `COMPOSE_PROJECT_NAME` before its `docker compose run --rm tent_tests ...` lines.
- `.claude/scripts/check_frontend.sh` — same, before its `docker compose run --rm frontend_dev ...` lines.
- `.claude/scripts/check_dev-api.sh` — same, before its `docker compose run --rm api_dev ...` lines.
- `.claude/scripts/check_product-dev-extending.sh` — same, before its `docker compose run --rm tent_tests ...` lines.
- `docker-compose.ports.yml` — replace each hardcoded host port (`8080`, `8040`, `8030`, `8050`, `3060`) with `${<VAR>:-<current value>}`, per the variable names above.
