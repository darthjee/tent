# Dev Application

The `dev/` directory contains a sample full-stack application used to test Tent end-to-end. It exercises Tent's proxy capabilities against a real backend and frontend.

---

## Overview

```
dev/
  api/        ← PHP backend (Apache + MySQL)
  frontend/   ← React 19 + Vite frontend
```

Tent acts as the reverse proxy in front of both: requests to `/persons` (and related routes) are forwarded to `api_dev`, and the frontend is served either via the Vite dev server (`frontend_dev`) or from pre-built static files.

---

## Backend (`dev/api/`)

A self-contained PHP API server that mirrors the same class-loading pattern as Tent (manual `require_once` in `loader.php`, no Composer autoload for runtime classes).

### Entry point

`dev/api/source/index.php` — configures the MySQL connection from environment variables, then registers routes:

| Method | Path                       | Endpoint class                |
|--------|----------------------------|-------------------------------|
| GET    | `/health`                  | `HealthCheckEndpoint`         |
| GET    | `/persons`                 | `ListPersonsEndpoint`         |
| POST   | `/persons`                 | `CreatePersonEndpoint`        |
| POST   | `/persons/:id/photo.json`  | `UploadPersonPhotoEndpoint`   |

Routes are registered with `Configuration::add('METHOD', '/path', EndpointClass::class)`.

### Request lifecycle

1. `Request` is instantiated from the current HTTP request.
2. `RequestHandler` matches the request against registered routes and calls the matched `Endpoint::handle()`.
3. Each endpoint returns a `Response` (body, HTTP status, headers).
4. Unmatched routes return a `MissingResponse` (404).

### Database

MySQL, accessed through `ApiDev\Mysql\Connection`. The `persons` table schema:

```sql
CREATE TABLE persons (
    id INT AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(100) NOT NULL,
    last_name  VARCHAR(100) NOT NULL,
    birthdate  DATE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
```

Migrations live in `dev/api/migrations/` as numbered `.sql` files (e.g. `0001_create_persons.sql`). They are **idempotent** and re-run every time via:

```bash
docker compose run --rm api_dev php bin/migrate_databases.php
```

### Adding an endpoint

1. Create the class in `dev/api/source/lib/api_dev/endpoints/`, extending `Endpoint` and implementing `handle(): Response`.
2. Add `require_once` in `dev/api/source/loader.php`.
3. Register the route in `dev/api/source/index.php`.

---

## Frontend (`dev/frontend/`)

A React 19 SPA built with Vite. It uses TanStack Query for data fetching and Bootstrap 5 for styling.

### Stack

| Tool | Purpose |
|------|---------|
| React 19 + Vite | Component rendering and build tooling |
| TanStack Query | Server state / data fetching |
| Bootstrap 5 | CSS framework |
| Sass | Extended CSS via `.scss` files |

### Structure

```
dev/frontend/
  assets/
    js/
      components/   ← React components (e.g. PersonList.jsx)
      clients/      ← Fetch wrappers (e.g. PersonClient.js)
    css/            ← Styles (.css / .scss)
  spec/             ← Jasmine tests
  index.html        ← App shell
  vite.config.js    ← Vite config
```

Entry point is `assets/js/main.jsx`, which mounts `<App>` inside a `QueryClientProvider`.

### Dev vs production mode

Controlled by `FRONTEND_DEV_MODE` in `.env`:

- `true` — Tent proxies requests to the Vite dev server (`frontend_dev:8080`). Hot Module Replacement works; changes reflect immediately without rebuilding.
- `false` — Tent serves the pre-built static files from `dev/frontend/dist/` (mounted into the Tent container at `source/static/`).

Build static files with:

```bash
docker compose run --rm frontend_dev npm run build
```

---

## Testing

### Backend — PHPUnit

Tests live in `dev/api/tests/unit/`, mirroring the source structure:

```
tests/
  unit/
    lib/
      api_dev/
        endpoints/    ← HealthCheckEndpointTest, ListPersonsEndpointTest, CreatePersonEndpointTest
        models/       ← MissingResponseTest, RequestTest, Person/*
      mysql/          ← ConnectionTest, MigrationTest, ModelConnectionTest, ...
  support/
    database_initializer.php
    models/MockRequest.php
    tests_loader.php
```

Run all dev API tests:

```bash
docker compose run --rm api_dev composer tests
```

Unit tests only (no DB required):

```bash
docker compose run --rm api_dev composer tests:unit
```

### Frontend — Jasmine

Specs live in `dev/frontend/spec/`, mirroring the source structure. The test runner is Jasmine, instrumented with nyc for coverage.

```
spec/
  clients/
    PersonClient/
      PersonClientList_spec.js
      PersonClientCreate_spec.js
  example_spec.js
```

HTTP calls are stubbed with Jasmine spies on `global.fetch` — no real network required.

Run:

```bash
docker compose run --rm frontend_dev npm test
```

### End-to-end harness (production image)

`harness/` runs the production `darthjee/tent` image as a black box and proxies real requests through it, while a test middleware emits a PHP warning and a stray `echo`. It proves that both stray-output defences work at runtime, each one on its own: L1, the image's `display_errors = Off`, and L2, [`OutputGuard`](architecture.md#outputguard-sourcesourcelibserviceoutputguardphp). The full rationale is in [issue #334](https://github.com/darthjee/tent/issues/334).

| Service | Image (L1) | `TENT_OUTPUT_GUARD` (L2) | Expected response |
|---------|------------|--------------------------|-------------------|
| `tent_harness` | production | unset (`discard`) | Body, status and headers identical to upstream; no `OutputGuard` or `ResponseSender` log line. |
| `tent_harness_log` | production | `log` | Identical to upstream; one `warn` byte-count line and one escaped `debug` excerpt line per request; no `ResponseSender` log line. |
| `tent_harness_off` | production | `off` | The `echo` followed by the upstream body, status 200, upstream `Content-Type` and `Set-Cookie` lost; no PHP warning in the body; one [`ResponseSender`](architecture.md#responsesender-sourcesourcelibserviceresponsesenderphp) `headers already sent` line per request, naming `SmokeOutputMiddleware.php`. Runs at `LOG_LEVEL=warn`, so that the line is written. |
| `tent_harness_dev_off` | `dev_tent-base` (`display_errors` on) | `off` | Warning and `echo` in the body, `/status/404` answered as 200 (negative control). |
| `tent_harness_dev_guard` | `dev_tent-base` | unset (`discard`) | Identical to upstream. |

On the production services the PHP warning must also reach stderr (once per request) and never stdout. `tent_harness` runs at `LOG_LEVEL=error`, which hides `warn` lines, so the absence of the `ResponseSender` line is really proven by `tent_harness_log`.

Run it:

```bash
make harness ARCH=<host arch>      # builds the verify tag, then runs the harness (amd64 or arm64)
make ci-verify-tent ARCH=<arch>    # or build once...
make ci-harness ARCH=<arch>        # ...and run against that tag as often as needed
```

It needs only Docker with Compose v2. It publishes no port, runs in a Compose project of its own (`tent-harness-<pid>`) which it removes on exit, and never touches the developer's stack. `TENT_HARNESS_READY_TIMEOUT` (seconds, default 60) bounds each readiness poll.

The `dev_tent-base` services mount the checked-out `source/`: they prove the ini divergence and the guard's independence from it, not the contents of a dev image. Their tag is written in `docker-compose.yml`, so a `BASE_VERSION` bump must update it too.

#### Reading a failure

Each check prints `PASS <service> <path> <check>`. The harness stops at the first failure, with a non-zero exit code, and prints the `FAIL` line, the difference found, the received headers and body, and the failing container's stderr.

`harness configuration not loaded or service not ready: <service>` means a readiness poll timed out. The following lines say whether the service never answered or answered something its mode does not allow. The latter is also how a regressed defence shows on `tent_harness_off` and the guarded services, since their readiness expectation depends on both layers.

#### Header comparison

Every upstream header must arrive with the same values in the same order, except `Date`, `Server`, `Connection`, `Keep-Alive`, `Transfer-Encoding` and `X-Powered-By`. One rewrite is expected: PHP appends `;charset=UTF-8` to a `text/*` `Content-Type` which declares no charset (`/robots.txt`), whatever the stray output.

#### Mutation checks

A harness which cannot fail proves nothing. After changing the assertions or the services, check that each regression below makes it exit non-zero. Each one is a temporary, uncommitted Compose override, added through `COMPOSE_FILE`:

```bash
COMPOSE_FILE=docker-compose.yml:/path/to/mutation.yml make ci-harness ARCH=<arch>
```

| Mutation (override) | Expected failure |
|---------------------|------------------|
| L1: mount a world-readable ini with `display_errors = On` on `tent_harness_off`, at `/usr/local/etc/php/conf.d/zz-display-errors.ini` | `tent_harness_off` readiness: the warning is in the body. |
| L2: `TENT_OUTPUT_GUARD: "off"` on `tent_harness_dev_guard` | `tent_harness_dev_guard` readiness: it answers 200 instead of 204. |
| `TENT_HARNESS_EMIT: ""` on `tent_harness_dev_off` | `tent_harness_dev_off` readiness: no warning in the body. |
| `TENT_HARNESS_EMIT: "warning"` on `tent_harness_dev_off` | Assertion `body contains 'tent smoke echo'`. |
| `TENT_OUTPUT_GUARD: "discard"` on `tent_harness_log` | Assertion on the missing `OutputGuard` `warn` line. |
| `LOG_LEVEL: error` on `tent_harness_off` | Assertion on the missing `ResponseSender` warning line. |
| Mount a `ResponseSender.php` which always logs the warning on `tent_harness_log`, at `/var/www/html/lib/service/ResponseSender.php` | Assertion `no ResponseSender warning on stderr`. |
| Mount a `ResponseSender.php` which logs `unknown location` as the origin on `tent_harness_off`, at the same path | Assertion `ResponseSender warning names SmokeOutputMiddleware.php:`. |

`make ci-harness VERSION=0.0.0` must fail with the "run `make ci-verify-tent` first" message, without pulling anything.

---

## CI (CircleCI)

The dev application has four dedicated CI jobs, all running in parallel with the main Tent test jobs:

| Job | What it does |
|-----|-------------|
| `dev_api_test` | Runs PHPUnit against a real MySQL 8.0 container (no mocks). Waits for DB readiness, creates the database, runs migrations, then runs `composer tests`. |
| `dev_api_checks` | Runs `composer lint` (PSR-12 via PHP_CodeSniffer). |
| `dev_frontend_test` | Installs dependencies with Yarn, runs `npm test` (Jasmine). |
| `dev_frontend_checks` | Installs dependencies with Yarn, runs `npm run lint` (ESLint). |

The `build-and-release` job (Docker image push) only runs after **all** test and check jobs pass.

On branches, the `verify-tent-linux` job (amd64) has an extra "End-to-end harness" step, which runs the [end-to-end harness](#end-to-end-harness-production-image) against the image the job has just built. It does not gate the tag release.

---

## Docker Compose services

| Service | Port | Image | Purpose |
|---------|------|-------|---------|
| `api_dev` | 8040 | `darthjee/dev_tent` | PHP/Apache backend; same base image as Tent. Mounts `dev/api/` as the app root. |
| `frontend_dev` | 8030 | `darthjee/node:0.2.1` | Vite dev server; mounts `dev/frontend/`. |
| `api_dev_mysql` | — | `mysql:9.3.0` | Database for the dev API. Data persisted in `docker_volumes/mysql_data/`. |
| `api_dev_phpmyadmin` | 8050 | `phpmyadmin/phpmyadmin` | Web UI for inspecting the MySQL database. |

The `harness_httpbin`, `tent_harness*` and `harness_client` services belong to the `harness` profile: a bare `docker compose up` neither starts nor lists them. See the [end-to-end harness](#end-to-end-harness-production-image). `tent_httpbin` and `harness_httpbin` share one `kennethreitz/httpbin` image, pinned by digest.

### Dependency chain

```
tent_app ──depends on──► api_dev ──depends on──► api_dev_mysql
                      └──depends on──► api_dev_phpmyadmin
         ──depends on──► frontend_dev
tent_tests ──depends on──► api_dev
           ──depends on──► tent_httpbin
```

`tent_tests` links `api_dev` under the hostname `api_dev`, and `tent_app` links it under `api` (used in proxy configuration rules).

### Environment variables (`.env`)

The MySQL connection is configured via environment variables consumed by `api_dev`:

| Variable | Default (index.php fallback) |
|----------|------------------------------|
| `API_DEV_MYSQL_HOST` | `localhost` |
| `API_DEV_MYSQL_DEV_DATABASE` | `api_tent_dev_db` |
| `API_DEV_MYSQL_USER` | `root` |
| `API_DEV_MYSQL_PASSWORD` | _(empty)_ |
| `API_DEV_MYSQL_PORT` | `3306` |
