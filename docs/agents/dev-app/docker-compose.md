# Docker Compose services

The ports below are published only through `docker-compose.ports.yml`, opted into by `make dev-up`/`make dev-api`; `docker-compose.yml` alone binds no host ports for these services.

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
