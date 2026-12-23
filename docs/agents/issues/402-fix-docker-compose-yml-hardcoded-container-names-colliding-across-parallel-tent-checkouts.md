# Fix docker-compose.yml hardcoded container names colliding across parallel Tent checkouts

## Context

`docker-compose.yml` hardcodes `container_name` for most services (`api_dev_mysql`, `tent_httpbin`, `tent_app`, `tent_tests`, `api_dev`, `api_dev_phpmyadmin`, `frontend_dev`, `tent_build`). Docker Compose normally namespaces container names by project (derived from `COMPOSE_PROJECT_NAME` or the project directory), but an explicit `container_name` overrides that and is used verbatim, regardless of which checkout or worktree the compose file lives in.

This becomes a real problem when more than one Tent checkout/worktree exists on the same host at the same time — for example, multiple Claude Code sessions each working a different issue in its own worktree. The first checkout to run `docker compose run tent_tests composer tests` (or `scripts/run_checks.sh tent`) claims the hardcoded names; every other concurrent checkout then fails immediately with a container-name conflict (`Error response from daemon: Conflict. The container name "/api_dev_mysql" is already in use...`) as soon as it tries to bring up `api_dev_mysql`, `tent_httpbin`, or any other hardcoded-name service.

This was discovered while working issue #388 (splitting `source/tests/unit/lib/models/FileCache` tests): three concurrent checkouts on this host (`/Users/darthjee/orca/workspaces/tent/refinement`, `/Users/darthjee/projetos/orca/tent`, `/Users/darthjee/projetos/mine/tent`) collided on `api_dev_mysql` and `tent_httpbin`, blocking `scripts/run_checks.sh tent` entirely until the other checkouts' containers were stopped — with no action available from inside the blocked checkout itself.

## What needs to be done

- **Compose config**: Remove (or parameterize) the hardcoded `container_name` entries in `docker-compose.yml` so Compose derives container names per-project instead — e.g. by dropping `container_name` and letting Compose's default `<project>_<service>_<n>` naming apply, or by making the name depend on `COMPOSE_PROJECT_NAME`/the checkout path. This should cover at least: `api_dev_mysql`, `tent_build`, `tent_tests`, `tent_app`, `api_dev`, `frontend_dev`, `api_dev_phpmyadmin`, `tent_httpbin`.
- **Cross-checkout references**: Check `scripts/run_checks.sh`, the `Makefile`, and anything else under `scripts/`/`dockerfiles/` that references these services by their current hardcoded container names (e.g. via `docker exec`, `docker logs`, or similar) and update them to resolve the container dynamically (e.g. via `docker compose ps -q <service>` or `docker compose exec`) instead of assuming a fixed name.
- **Host port conflicts**: Confirm whether the same problem applies to the hardcoded host-side ports (`8080`, `8040`, `8030`, `8050`, `3060`, etc.) — if two checkouts also can't bind the same host ports concurrently, note this as a known follow-on limitation (not necessarily fixed by this issue) or scope it in if it's a quick companion fix (e.g. letting Compose assign ephemeral host ports, or documenting `COMPOSE_PROJECT_NAME` usage per checkout).
- **Docs**: Update any developer-facing documentation describing how to run the dev stack from multiple checkouts (e.g. `docs/agents/dev-app.md`, `AGENTS.md`, or contributing docs) to mention that each checkout/worktree can now run its own isolated stack, and how (e.g. setting `COMPOSE_PROJECT_NAME` per checkout, or relying on Compose's default per-directory project naming) if any manual step is still required after the fix.

## Acceptance criteria

- [ ] `docker-compose.yml` no longer hardcodes `container_name` for services that are expected to run concurrently from multiple checkouts (at minimum `api_dev_mysql`, `tent_httpbin`, `tent_tests`, `tent_app`, `api_dev`, `frontend_dev`, `api_dev_phpmyadmin`, `tent_build`), or those names are otherwise parameterized per-checkout.
- [ ] Running `docker compose run tent_tests composer tests` (or `scripts/run_checks.sh tent`) from two separate Tent checkouts/worktrees on the same host at the same time no longer fails with a container-name conflict.
- [ ] Any script or Makefile target that referenced the old hardcoded container names directly is updated to resolve containers via Compose (e.g. `docker compose ps`/`exec`) instead, and still works correctly for a single checkout.
- [ ] Known remaining limitations (e.g. host port collisions) are documented if not fixed in this issue.
- [ ] Relevant developer documentation is updated to describe running concurrent dev stacks from multiple checkouts.
