# Infra Plan: Fix docker-compose.yml hardcoded container names colliding across parallel Tent checkouts

Main plan: [plan.md](plan.md)

## Context

`docker-compose.yml` hardcodes `container_name` on 8 services (`api_dev_mysql`, `tent_build`, `tent_tests`, `tent_app`, `api_dev`, `frontend_dev`, `api_dev_phpmyadmin`, `tent_httpbin`). Compose normally namespaces container names per `COMPOSE_PROJECT_NAME`, but an explicit `container_name` overrides that and is used verbatim regardless of checkout. Two or more Tent checkouts/worktrees on the same host collide on these names the moment a second one tries to run `.claude/scripts/check_tent.sh` (or any other script hitting the same services).

Dropping `container_name` alone is not enough: Compose's default project name comes from the directory *basename*, and the original collision involved two checkouts sharing the same leaf directory name (`tent`). So `COMPOSE_PROJECT_NAME` must be derived from the absolute checkout path instead, and wired automatically into every entry point that already invokes `docker compose` or `make` — no developer action per checkout.

## Steps

- [01 — Add a per-checkout COMPOSE_PROJECT_NAME helper and drop hardcoded container names](infra/01-add-compose-project-name-helper.md)
- [02 — Wire the helper into every entry point and parameterize host ports](infra/02-wire-entry-points-and-ports.md)
- [03 — Update developer documentation](infra/03-update-docs.md)

## Notes

- Ad hoc `docker compose ...` commands typed directly (bypassing the `Makefile`/`.claude/scripts/check_*.sh` entry points) still fall back to Compose's basename-derived default unless the developer exports `COMPOSE_PROJECT_NAME` themselves first — document the one-line export as the documented escape hatch for that case (see step 03). This does not affect the issue's reported scenario, which is fully covered by step 02's entry points.
- The `harness` profile services (`harness_httpbin`, `tent_harness*`, `tent_harness_dev_*`, `harness_client`) already have no `container_name` and are left untouched.
- `docker_volumes/*` bind mounts are already per-checkout (relative paths) and need no change.
- No CI job invokes `docker compose run` against these services (CI uses `make ci-*`/image-build/harness targets only), so there is no `## CI Checks` entry for this plan.
