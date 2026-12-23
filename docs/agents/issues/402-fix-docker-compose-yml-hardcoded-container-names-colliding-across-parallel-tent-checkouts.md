# Issue: Fix docker-compose.yml hardcoded container names colliding across parallel Tent checkouts

## Description

`docker-compose.yml` hardcodes `container_name` for most services (`api_dev_mysql`, `tent_httpbin`, `tent_app`, `tent_tests`, `api_dev`, `api_dev_phpmyadmin`, `frontend_dev`, `tent_build`). Docker Compose normally namespaces container names by project (derived from `COMPOSE_PROJECT_NAME` or the project directory), but an explicit `container_name` overrides that and is used verbatim, regardless of which checkout or worktree the compose file lives in.

This was discovered while working issue #388 (splitting `source/tests/unit/lib/models/FileCache` tests): three concurrent checkouts on one host (`/Users/darthjee/orca/workspaces/tent/refinement`, `/Users/darthjee/projetos/orca/tent`, `/Users/darthjee/projetos/mine/tent`) collided on `api_dev_mysql` and `tent_httpbin`, blocking `.claude/scripts/check_tent.sh` entirely until the other checkouts' containers were stopped — with no action available from inside the blocked checkout itself. Two of those three checkouts share the same leaf directory name (`tent`), which matters for the solution below.

## Problem

Running `docker compose run tent_tests composer tests` (or `.claude/scripts/check_tent.sh`) from more than one Tent checkout/worktree on the same host at the same time fails immediately with a container-name conflict (`Error response from daemon: Conflict. The container name "/api_dev_mysql" is already in use...`), because the hardcoded `container_name` is claimed by whichever checkout runs first — a real scenario when multiple Claude Code sessions each work a different issue in their own worktree.

## Expected Behavior

- Running `.claude/scripts/check_tent.sh` (or `docker compose run tent_tests composer tests`) from two separate Tent checkouts/worktrees at the same time no longer fails with a container-name conflict — including two checkouts that happen to share the same leaf directory name.
- `docker-compose.yml` no longer hardcodes `container_name` for `api_dev_mysql`, `tent_httpbin`, `tent_tests`, `tent_app`, `api_dev`, `frontend_dev`, `api_dev_phpmyadmin`, `tent_build`.
- Isolation is automatic: no developer action is needed per checkout, and `COMPOSE_PROJECT_NAME` is derived from each checkout's absolute path rather than its (possibly duplicate) directory basename.
- `make dev-up`/`make dev-api` can also run from two checkouts concurrently on different host ports, via env-var overrides on `docker-compose.ports.yml` defaulting to today's values.
- `AGENTS.md` and `docs/agents/dev-app/docker-compose.md` describe this per-checkout isolation and the new port override variables.

## Solution

**Compose config.** Drop `container_name` from the 8 affected services (`api_dev_mysql`, `tent_build`, `tent_tests`, `tent_app`, `api_dev`, `frontend_dev`, `api_dev_phpmyadmin`, `tent_httpbin`) and let Compose derive names from `COMPOSE_PROJECT_NAME` instead (`<project>_<service>_<n>`).

Dropping `container_name` alone is **not sufficient**: Compose's default project name is derived from the *directory basename*, not the full checkout path — and the original collision involved `/Users/darthjee/projetos/orca/tent` and `/Users/darthjee/projetos/mine/tent`, two checkouts with the same leaf directory name (`tent`). Relying on default basename-derived naming would still collide for exactly that case, and requiring every developer to remember to rename/export something per checkout reproduces the original failure mode (the bug was discovered precisely because nobody did that).

So, alongside dropping `container_name`, `COMPOSE_PROJECT_NAME` must be set automatically, derived from something unique per checkout (the absolute repo path, not just its basename) rather than left to Compose's default or to a manual per-checkout step. Concretely: wire a computed `COMPOSE_PROJECT_NAME` (e.g. a short hash of the absolute repo root path) into every entry point that invokes `docker compose` directly — the `Makefile` targets and `.claude/scripts/check_*.sh` — so it's in effect with zero developer action, matching how these commands are invoked today per `AGENTS.md`. The exact mechanism (an env var exported by a small shared helper sourced by both, vs. another approach) is left to `plan-issue`; what matters for this issue is "automatic and path-derived," not "basename-derived" or "manual."

**Cross-checkout references.** Already checked: `Makefile`, `.claude/scripts/check_tent.sh`, `check_frontend.sh`, `check_product-dev-extending.sh`, and `AGENTS.md`'s documented commands all invoke services by *service* name only (`docker compose run --rm <service> ...`), never by the hardcoded `container_name`. There is nothing to update here — this is satisfied by the compose-config change alone, with no script changes required. (The issue originally referenced `scripts/run_checks.sh`, which doesn't exist in this repo — the actual equivalent is `.claude/scripts/check_tent.sh`.)

**Host port conflicts.** `docker-compose.ports.yml` hardcodes host-side ports (`8080`, `8040`, `8030`, `8050`, `3060`) for `tent_app`, `api_dev`, `frontend_dev`, `api_dev_phpmyadmin`, `tent_httpbin` — opt-in, applied only by `make dev-up`/`make dev-api`, not by the `tent_tests`-based check scripts that triggered this issue. Scoping this in as a quick companion fix: parameterize each port with an env-var override defaulting to today's value (e.g. `${TENT_APP_PORT:-8080}:80`), so a second checkout that also needs `make dev-up`/`make dev-api` running concurrently can pick different host ports. Document the override variables alongside the `COMPOSE_PROJECT_NAME` behavior.

**Backward compatibility.** Any ad hoc `docker exec <old-container-name>`/`docker logs <old-container-name>` a developer might type from muscle memory will stop working once `container_name` is dropped. `AGENTS.md` already recommends `docker compose exec`/`docker compose run` over raw `docker exec`, so document the change as "use the service name via `docker compose`, not the old fixed container name."

**Testing strategy.** This is dev-tooling config, not application code — no PHPUnit/Jasmine coverage applies. Verify manually: check out two worktrees of this repo (ideally reproducing the original bug by giving them the same leaf directory name), run `.claude/scripts/check_tent.sh` from both at the same time, and confirm `docker compose ps` shows distinct, correctly-isolated container names in each with no conflict.

**Performance & security.** Not applicable — this only changes local dev-tooling naming/isolation; no production code path or attack surface is touched.

**Out of scope / already fine as-is** (confirmed by inspection, no change needed): the `harness` profile services (`harness_httpbin`, `tent_harness*`, `tent_harness_dev_*`, `harness_client`) never set `container_name`; `docker_volumes/*` bind mounts are already per-checkout since they're relative to each checkout's own working tree; CI runners don't run concurrent checkouts of the same repo on one host, so pipeline behavior is unaffected.

## Benefits

- Multiple Claude Code sessions / developers can each work a different issue in their own Tent worktree on the same host without blocking each other's test runs.
- Removes a recurring, hard-to-diagnose `docker compose` failure that currently requires manually hunting down and stopping another checkout's containers.
- No new manual setup step per checkout — the fix holds regardless of how a worktree happens to be named.
