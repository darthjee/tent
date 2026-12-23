# Issue: Split docker-compose ports into an opt-in docker-compose.ports.yml

## Description
`docker-compose.yml` publishes ports directly on several services: `tent_app` (8080), `api_dev` (8040), `frontend_dev` (8030), `api_dev_phpmyadmin` (8050), and `tent_httpbin` (3060). `tent_tests` depends on `tent_httpbin` and `api_dev` (which itself depends on `api_dev_phpmyadmin`), so running `make tests` binds host ports 3060, 8040, and 8050 even though the test container never needs to be reached from the host.

This mirrors a problem already solved in majora (see `~/messages/ports.yml`): keep `ports:` out of the base `docker-compose.yml` entirely, and move all port publishing into a separate, explicitly opt-in `docker-compose.ports.yml`. Containers that need to talk to each other do so over the Compose network by service name / link alias plus the container port — they never need a published host port for that.

## Problem
Tests currently bind host ports they don't need, risking collisions with other projects' containers or a local service already using the same port.

## Solution
- Move the `ports:` entries for `tent_app`, `api_dev`, `frontend_dev`, `api_dev_phpmyadmin`, and `tent_httpbin` out of `docker-compose.yml` and into a new `docker-compose.ports.yml`, binding every port to `127.0.0.1` (matching majora's pattern and tent's own development convention — tightening today's `0.0.0.0` bindings).
- `make tests` and `make dev` stay exactly as they are (base file only): no host ports bound, so they can never collide with another project's container or a local service.
- `make dev-up` and `make dev-api` are updated to pass `-f docker-compose.yml -f docker-compose.ports.yml`, so they keep publishing the same ports as today, now restricted to localhost.

### Scope boundaries
In scope: `docker-compose.yml`, the new `docker-compose.ports.yml`, and the `dev-up`/`dev-api` Makefile targets. `tests` and `dev` targets are touched only in the sense that they keep working unchanged (base file only).

Out of scope: the `harness` profile services already publish no host ports (they talk over the Compose network via `links:` only) and are unaffected. CI (`.circleci/config.yml`) does not invoke `docker compose`/`docker-compose` directly or depend on any of these host ports — it only calls the existing Makefile/scripts targets, so it needs no changes.

### Alternative solutions considered
- **Ephemeral/random host ports** (omit the host side, e.g. `ports: ["80"]`): avoids collisions but breaks the fixed, documented URLs (`localhost:8080`, `:8040`, `:8030`, `:8050`, `:3060`) that `README.md`, `AGENTS.md`, and the `dev/api`/`dev/frontend` READMEs rely on.
- **Keep one file, just make the host port configurable via env var**: doesn't fix the actual problem — `tests`/`dev` would still publish a port by default unless every invocation overrode it.
- **Opt-in `docker-compose.ports.yml`** (chosen): matches the proven pattern already used in majora; `tests`/`dev` never bind a host port, and `dev-up`/`dev-api` keep today's fixed, documented ports by passing `-f` explicitly.

### Edge cases
- Harness profile services: unaffected, already port-free (confirmed by reading `docker-compose.yml` and `harness/run.sh`).
- CI: unaffected, confirmed no workflow/script depends on these ports or calls `docker compose` directly outside the Makefile targets.

### Backward compatibility
No behavior change for `make dev-up`/`make dev-api` beyond the tightened `127.0.0.1` binding. `make tests`/`make dev` lose host port publishing they never actually needed (tests reach `tent_httpbin`/`api_dev` over the Compose network already, by service name/link alias). `AGENTS.md`'s port table and `docs/agents/dev-app/docker-compose.md` get a one-line note that the ports come from `docker-compose.ports.yml` and are only published via `dev-up`/`dev-api`.

### Testing strategy
Manual verification (no automated test covers Compose config itself):
- `make tests` — confirm via `docker ps` that no host ports are published for `tent_httpbin`, `api_dev`, or `api_dev_phpmyadmin` while tests run.
- `make dev-up` — confirm `curl localhost:8080` (and the other documented ports) still responds as before.
- `make dev-api` — confirm `curl localhost:8040` still responds.

## Benefits
- `make tests`/`make dev` never bind a host port, so they can't collide with another project's container or a local service using the same port.
- Dev ports are restricted to `127.0.0.1` instead of the whole LAN, reducing exposure.
- No behavior change for `make dev-up`/`make dev-api` beyond that tightened binding.
