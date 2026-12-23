# Infra Plan: Split docker-compose ports into an opt-in docker-compose.ports.yml

Main plan: [plan.md](plan.md)

## Implementation Steps

### Step 1 — Split port publishing into an opt-in docker-compose.ports.yml
Move the `ports:` blocks for `tent_app`, `api_dev`, `frontend_dev`,
`api_dev_phpmyadmin`, and `tent_httpbin` out of `docker-compose.yml` into a
new `docker-compose.ports.yml`, bound to `127.0.0.1` instead of today's
`0.0.0.0` (same host:container mapping, just a tighter bind address). Update
the Makefile's `dev-up` and `dev-api` targets to add
`-f docker-compose.yml -f docker-compose.ports.yml` to the `docker compose`
invocation, so they keep publishing the same ports as today. `tests` and
`dev` targets are untouched, so they keep binding no host ports.

### Step 2 — Note the new ports file in the docs
Add a one-line note to `AGENTS.md`'s port table and to
`docs/agents/dev-app/docker-compose.md` that these ports are published only
through `docker-compose.ports.yml`, opted into by `make dev-up`/
`make dev-api`, so a reader checking `docker-compose.yml` directly isn't
surprised not to see them there.

## Files to Change
- `docker-compose.yml` — remove the `ports:` entries for `tent_app`,
  `api_dev`, `frontend_dev`, `api_dev_phpmyadmin`, and `tent_httpbin`.
- `docker-compose.ports.yml` (new) — add those same five services, each with
  only its `ports:` entry, bound to `127.0.0.1`.
- `Makefile` — `dev-up` and `dev-api` targets pass
  `-f docker-compose.yml -f docker-compose.ports.yml`.
- `AGENTS.md` — one-line note next to the port table.
- `docs/agents/dev-app/docker-compose.md` — one-line note about the new
  ports file.

## Notes
- Harness profile services and CI are confirmed unaffected: harness already
  publishes no host ports, and `.circleci/config.yml` never invokes
  `docker compose`/`docker-compose` directly or depends on these ports.
- No automated test covers Compose config; verify manually — `make tests`
  binds no host port (check via `docker ps`), and `make dev-up`/
  `make dev-api` still respond on `localhost:8080`/`:8040`/etc.
