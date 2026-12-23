# Docker Compose services

The ports below are published only through `docker-compose.ports.yml`, opted into by `make dev-up`/`make dev-api`; `docker-compose.yml` alone binds no host ports for these services. Each port is overridable via an env var defaulting to today's value: `TENT_APP_PORT` (`8080`), `API_DEV_PORT` (`8040`), `FRONTEND_DEV_PORT` (`8030`), `API_DEV_PHPMYADMIN_PORT` (`8050`), `TENT_HTTPBIN_PORT` (`3060`) — so a second checkout can run `make dev-up`/`make dev-api` concurrently on different host ports (e.g. `TENT_APP_PORT=8081 make dev-up`).

| Service | Port | Image | Purpose |
|---------|------|-------|---------|
| `api_dev` | 8040 | `darthjee/dev_tent` | PHP/Apache backend; same base image as Tent. Mounts `dev/api/` as the app root. |
| `frontend_dev` | 8030 | `darthjee/node:0.2.1` | Vite dev server; mounts `dev/frontend/`. |
| `api_dev_mysql` | — | `mysql:9.3.0` | Database for the dev API. Data persisted in `docker_volumes/mysql_data/`. |
| `api_dev_phpmyadmin` | 8050 | `phpmyadmin/phpmyadmin` | Web UI for inspecting the MySQL database. |

The `harness_httpbin`, `tent_harness*` and `harness_client` services belong to the `harness` profile: a bare `docker compose up` neither starts nor lists them. See the [end-to-end harness](end-to-end-harness.md). `tent_httpbin` and `harness_httpbin` share one `kennethreitz/httpbin` image, pinned by digest.

## Dependency chain

```
tent_app ──depends on──► api_dev ──depends on──► api_dev_mysql
                      └──depends on──► api_dev_phpmyadmin
         ──depends on──► frontend_dev
tent_tests ──depends on──► api_dev
           ──depends on──► tent_httpbin
```

`tent_tests` links `api_dev` under the hostname `api_dev`, and `tent_app` links it under `api` (used in proxy configuration rules).

## Environment variables (`.env`)

The MySQL connection is configured via environment variables consumed by `api_dev`:

| Variable | Default (index.php fallback) |
|----------|------------------------------|
| `API_DEV_MYSQL_HOST` | `localhost` |
| `API_DEV_MYSQL_DEV_DATABASE` | `api_tent_dev_db` |
| `API_DEV_MYSQL_USER` | `root` |
| `API_DEV_MYSQL_PASSWORD` | _(empty)_ |
| `API_DEV_MYSQL_PORT` | `3306` |

## Per-checkout isolation

None of the services above hardcode `container_name` anymore, so Compose names their containers `<project>_<service>_<n>`, namespaced by `COMPOSE_PROJECT_NAME`. Compose's own default for that project name is the checkout's directory *basename*, which two sibling checkouts/worktrees can share (e.g. two clones both named `tent`) and would still collide.

To avoid that, `scripts/compose_project_name.sh` derives a project name from the checkout's absolute path instead, and every committed entry point exports it automatically:

- the `Makefile` exports it near the top, so every target that shells out to `docker compose` (`make tests`, `make dev`, `make dev-api`, `make dev-up`) is isolated;
- `.claude/scripts/check_tent.sh`, `check_frontend.sh`, `check_dev-api.sh`, and `check_product-dev-extending.sh` export it before their `docker compose run` lines.

No developer action is needed for either of those. If you type a bare `docker compose ...` command directly in a shell, outside those entry points, get the same isolation by running this once in that shell session first:

```bash
export COMPOSE_PROJECT_NAME="$(./scripts/compose_project_name.sh)"
```

Because `container_name` is no longer fixed, ad hoc `docker exec <old-container-name>`/`docker logs <old-container-name>` commands typed from muscle memory (e.g. `docker exec api_dev_mysql ...`) no longer work. Use `docker compose exec <service> ...` / `docker compose logs <service>` instead, which resolve by service name under whichever project is active.
