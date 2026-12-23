# Update developer documentation

Document the new per-checkout isolation and the port override variables, and give developers the one-line escape hatch for ad hoc `docker compose` commands typed outside the `Makefile`/`.claude/scripts/check_*.sh` entry points (which stay automatic; only a bare, direct `docker compose` invocation needs it).

## Files to Change

- `AGENTS.md` — in the `## Commands`/`## Services` sections: note that `make`/`.claude/scripts/check_*.sh` already isolate each checkout's containers automatically (via `scripts/compose_project_name.sh`), and that a bare `docker compose ...` typed directly should first run `export COMPOSE_PROJECT_NAME="$(./scripts/compose_project_name.sh)"` in that shell session to get the same isolation. Mention the new `TENT_APP_PORT`/`API_DEV_PORT`/`FRONTEND_DEV_PORT`/`API_DEV_PHPMYADMIN_PORT`/`TENT_HTTPBIN_PORT` overrides next to the existing ports table.
- `docs/agents/dev-app/docker-compose.md` — add a short section describing that `container_name` is no longer hardcoded, that `COMPOSE_PROJECT_NAME` is derived per-checkout from the absolute path (not the directory basename), and how to get the same isolation for an ad hoc `docker compose` command (same one-line export as above). Mention the new port override variables alongside the existing `docker-compose.ports.yml` note.
