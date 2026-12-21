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

`harness/` runs the production `darthjee/tent` image as a black box and proxies real requests through it, while a test middleware emits a PHP warning and a stray `echo`. It proves that both stray-output defences work at runtime, each one on its own: L1, the image's `display_errors = Off`, and L2, [`OutputGuard`](architecture/request-lifecycle.md#outputguard-sourcesourcelibserviceoutputguardphp). The full rationale is in [issue #334](https://github.com/darthjee/tent/issues/334).

On request, the same middleware also fails the request, to prove that the guard answers a clean `500` for it (see [Failure paths](#failure-paths) and [issue #346](https://github.com/darthjee/tent/issues/346)), or sends the head of a response before failing, to prove that the guard then leaves the response as it was sent (see [Partial responses](#partial-responses) and [issue #350](https://github.com/darthjee/tent/issues/350)).

The table shows how each service answers a normal request. `TENT_HARNESS_EMIT` is `warning,echo` on all of them. In the `TENT_HARNESS_FAIL` column, the failure triggers are the six of [Failure paths](#failure-paths), and the partial triggers the ten of [Partial responses](#partial-responses).

| Service | Image (L1) | `TENT_OUTPUT_GUARD` (L2) | `TENT_HARNESS_FAIL` | Expected response |
|---------|------------|--------------------------|---------------------|-------------------|
| `tent_harness` | production | unset (`discard`) | failure and partial triggers | Body, status and headers identical to upstream; no `OutputGuard` or `ResponseSender` log line. |
| `tent_harness_log` | production | `log` | failure and partial triggers | Identical to upstream; one `warn` byte-count line and one escaped `debug` excerpt line per request; no `ResponseSender` log line. |
| `tent_harness_off` | production | `off` | `exception` | The `echo` followed by the upstream body, status 200, upstream `Content-Type` and `Set-Cookie` lost; no PHP warning in the body; one [`ResponseSender`](architecture/request-lifecycle.md#responsesender-sourcesourcelibserviceresponsesenderphp) `headers already sent` line per request, naming `SmokeOutputMiddleware.php`. Runs at `LOG_LEVEL=warn`, so that the line is written. |
| `tent_harness_dev_off` | `dev_tent-base` (`display_errors` on) | `off` | failure triggers | Warning and `echo` in the body, `/status/404` answered as 200 (negative control). |
| `tent_harness_dev_guard` | `dev_tent-base` | unset (`discard`) | failure and partial triggers | Identical to upstream. |

On the production services the PHP warning of a normal request must also reach stderr (once per request) and never stdout. `tent_harness` runs at `LOG_LEVEL=error`, which hides `warn` lines, so the absence of the `ResponseSender` line is really proven by `tent_harness_log`.

#### Failure paths

`GET /__harness/fail/<trigger>` makes `SmokeOutputMiddleware` fire `<trigger>`, after the stray output of the same request, but only when the service lists it in `TENT_HARNESS_FAIL` (comma separated; unset or empty allows none). A trigger which is not allowed is proxied like any other request. No trigger lets the request reach the handler, and `fatal` and `oom` lower their own limit for that request only.

| Trigger | What it does | Error line of the guard |
|---------|--------------|-------------------------|
| `exception` | Throws a `RuntimeException` carrying the marker. | `OutputGuard request failed: <type> in <file>:<line>; answered 500` |
| `error` | Instantiates a class which does not exist. | Same as `exception`. |
| `fatal` | Busy loops past `set_time_limit(1)`. | Same as `exception`. |
| `oom` | Allocates past a memory limit lowered to little above the current usage. | Same as `exception`. |
| `swallow` | Installs an exception handler which prints the marker without rethrowing, then throws. | `OutputGuard request ended before the response was sent; answered 500` |
| `exit` | Prints the marker and calls `exit()`. | Same as `swallow`. |

The marker is `SmokeOutputMiddleware::MARKER`, a fixed public string used only to detect leaks.

| Service | Failure triggers requested | Asserted on each of them |
|---------|----------------------------|--------------------------|
| `tent_harness` | all | The clean `500` (below). On stderr, one guard error line, and neither the marker nor the leak token on any `OutputGuard` line. PHP's own `PHP Fatal error` line is present when PHP raises an error; for `swallow` and `exit`, no new line carries the marker. |
| `tent_harness_log` | all | The clean `500`. On stderr, one guard error line without marker or leak token. When PHP raises an error, an `OutputGuard failure message:` `debug` line carrying the leak token; for `swallow` and `exit`, the discarded-bytes `warn` line and the `debug` excerpt carrying the marker. No `ResponseSender` line. |
| `tent_harness_dev_guard` | all | The clean `500` only: `log_errors` is not configured in the dev image, so its stderr is no contract. |
| `tent_harness_off` | `exception` | Containment only: the stray `echo` in the body and the marker on stderr. |
| `tent_harness_dev_off` | all | Containment only: the stray `echo` and the leak token in the body, plus `Fatal error` when PHP raises an error. |

The leak token is the text which gives a failure away: the marker for `exception`, `swallow` and `exit`, the missing class name for `error`, `Maximum execution time` for `fatal` and `Allowed memory size` for `oom`.

A clean `500` means:

- a body byte-identical to `ServerErrorResponder::BODY`;
- `Content-Type: text/plain;charset=UTF-8` and `Cache-Control: no-store`, with no other header besides `Content-Length` (and the [ignored ones](#header-comparison));
- no marker, leak token, PHP diagnostic or absolute path in the body.

Around these paths, the harness also checks the following:

- **Before any service starts**, the image under test ships no harness code (`image no harness code`, inspected without the configuration mount), and the expected body is read from `ServerErrorResponder::BODY`: from the image for the production services, from the working tree for the dev ones. No fixture is committed.
- **No upstream reference** is fetched for a failure path. After each one, a guarded service is asked for `/json` again, which must match the upstream (`service still healthy after <path>`). Apache closes the connection after a `500`, so this is a separate request and nothing is claimed about which worker answers it.
- **Gating:** `/__harness/fail/fatal` on `tent_harness_off`, which does not allow it, must be proxied (`trigger refused when not allowed`). With the guard off, that is the stray `echo` followed by the upstream's `404` body, status 200, and a `ResponseSender` line reporting the dropped status 404.
- A failure request times out after 10 seconds, so that a limit which does not apply fails the run quickly.

#### Partial responses

When a request fails after its status and headers were already sent, [`OutputGuard`](architecture/request-lifecycle.md#outputguard-sourcesourcelibserviceoutputguardphp) cannot answer a `500`: it leaves the response alone and only logs the failure. Two more trigger families reach that branch. Both are requested as `GET /__harness/fail/<family>-<kind>`, gated by `TENT_HARNESS_FAIL` like the failure triggers. They send the same head, then fail like the failure trigger `<kind>`.

| Family | How the head is sent | `<kind>` | Body sent |
|--------|----------------------|----------|-----------|
| `flush-` | A bare `flush()`, with the guard's buffer left open. Under mod_php this is enough for `headers_sent()` to be true. | all six | empty |
| `stream-` | Every output buffer is ended, the guard's included, then the head and `SmokeOutputMiddleware::PARTIAL_BODY` are written and flushed. | `exception`, `error`, `fatal`, `oom` | exactly `tent harness partial body` and a newline |

`stream-` has no `swallow` or `exit` variant: without the guard's buffer, the marker they print would reach the client.

The head is status `203`, `Content-Type: text/plain` (received as `text/plain;charset=UTF-8`) and `X-Tent-Harness-Partial: flush` or `stream`.

| Service | Asserted on each partial trigger |
|---------|----------------------------------|
| `tent_harness` | The untouched response (below). On stderr, one guard error line ending in `headers already sent, response left as is`, and neither the marker nor the leak token on any `OutputGuard` line. PHP's own `PHP Fatal error` line is present when PHP raises an error; for `flush-swallow` and `flush-exit`, no new line carries the marker. No `ResponseSender` line, which `LOG_LEVEL=error` would hide anyway: `tent_harness_log` is what proves it. |
| `tent_harness_log` | The untouched response. On stderr, the same guard error line, without marker or leak token. When PHP raises an error, an `OutputGuard failure message:` `debug` line carrying the leak token. The discarded-bytes `warn` line counts 16 bytes (the stray `echo`), or 41 for `flush-swallow` and `flush-exit` (the marker too), and is absent for `flush-oom`. One `buffer was closed before the response was sent` warning for every `stream-` trigger, none for any `flush-` trigger. No `ResponseSender` line. |
| `tent_harness_dev_guard` | The untouched response only. |

An untouched response means:

- it ends cleanly (`curl` exits with zero);
- status `203`, with the `Content-Type` and `X-Tent-Harness-Partial` of the head, in a single status line and header block;
- a body byte-identical to the one of the family, so that nothing was appended after the head;
- no marker, leak token, PHP diagnostic or absolute path in the body.

The guard error line is the one of the [failure triggers](#failure-paths) with `headers already sent, response left as is` instead of `answered 500`. For `flush-swallow` and `flush-exit` it therefore says that the request ended before the response was sent, although the head was sent. Each request is followed by the same `service still healthy` check.

Two of the warnings asserted on `tent_harness_log` depend on how the guard's buffer went away:

- After an out of memory error PHP removes the output buffers itself, without handing their content to the guard, so `flush-oom` has no discarded bytes to report. `stream-oom` reports them, as the guard received them when the trigger ended its buffer.
- The `stream-` triggers end the guard's buffer before failing, so the guard reports it as closed early. On `flush-` the buffer is still in place or, for `flush-oom`, was wiped by PHP, so that warning would be a false positive.

The guard-off services allow no partial trigger: with the guard off, the stray `echo` sends the headers before a trigger can set its own.

Run it:

```bash
make harness ARCH=<host arch>      # builds the verify tag, then runs the harness (amd64 or arm64)
make ci-verify-tent ARCH=<arch>    # or build once...
make ci-harness ARCH=<arch>        # ...and run against that tag as often as needed
```

It needs only Docker with Compose v2. It publishes no port, runs in a Compose project of its own (`tent-harness-<pid>`) which it removes on exit, and never touches the developer's stack. `TENT_HARNESS_READY_TIMEOUT` (seconds, default 60) bounds each readiness poll.

The `dev_tent-base` services mount the checked-out `source/`: they prove the ini divergence and the guard's independence from it, not the contents of a dev image. Their tag is written in `docker-compose.yml`, so a `BASE_VERSION` bump must update it too.

#### Reading a failure

Each check prints `PASS <service> <path> <check>` (the checks which send no request have no path, as `PASS image no harness code`). The harness stops at the first failure, with a non-zero exit code, and prints the `FAIL` line, the difference found, the received headers and body, and the failing container's stderr.

On the [failure paths](#failure-paths):

- `FAIL <service> /__harness/fail/<trigger> status 500`, with a `404` received, means that the trigger did not fire: it is missing from `TENT_HARNESS_FAIL`, or the middleware ignored it, so the request was proxied.
- `FAIL image no harness code` means that the tested image carries a file declaring `namespace Harness` (the files are listed), or that it could not be inspected.
- `service still healthy after <path>: ...` means that the request following a failure was not answered like the upstream.
- `trigger refused when not allowed: ...` means that a trigger which the service does not list was not proxied.

On the [partial responses](#partial-responses):

- `FAIL <service> /__harness/fail/<family>-<kind> status 203`, with a `404` and the upstream's error page received, means that the trigger did not fire: it is missing from that service's `TENT_HARNESS_FAIL`, or the middleware ignored it. With a `200`, output reached the client before the head was set.
- `body is exactly what the trigger sent`: extra bytes mean that something was appended after the head. An empty `stream-` body means that the output never left a buffer.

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

The rows below cover the failure paths. Mounted variants replace the image's copy under `/var/www/html/` (for `tent_harness_dev_guard`, under `/home/app/app/source/`).

| Mutation (override) | Expected failure |
|---------------------|------------------|
| Remove one failure trigger from `TENT_HARNESS_FAIL` on `tent_harness` (one run per trigger) | `/__harness/fail/<trigger> status 500`. |
| `TENT_HARNESS_FAIL: ""` on `tent_harness` | `tent_harness /__harness/fail/exception status 500`. |
| `TENT_HARNESS_FAIL: ""` on `tent_harness_dev_guard` | `tent_harness_dev_guard /__harness/fail/exception status 500`. |
| `TENT_HARNESS_FAIL: ""` on `tent_harness_off` | Assertion on the missing marker stderr line. |
| `TENT_HARNESS_FAIL: ""` on `tent_harness_dev_off` | Assertion `body contains 'tent-harness-marker-5e1f'`. |
| `TENT_HARNESS_FAIL: "exception,fatal"` on `tent_harness_off` | The gating check, `trigger refused when not allowed`. |
| `TENT_OUTPUT_GUARD: "off"` on `tent_harness_log` | `tent_harness_log` readiness. |
| Mount an `index.php` which turns the guard off for `/__harness/` requests only on `tent_harness_log` | `tent_harness_log /__harness/fail/exception status 500`. |
| Mount a `ServerErrorResponder.php` which prints the marker, on `tent_harness` or on `tent_harness_dev_guard` | Assertion `no marker in body`. |
| Mount an `OutputGuard.php` which prints the marker into the body on `tent_harness` | Assertion `no marker in body`. |
| Mount a `ServerErrorResponder.php` which prints extra bytes on `tent_harness` | Assertion `body is the server error fixture`. |
| Mount a `ServerErrorResponder.php` which prints `/var/www/html` on `tent_harness` | Assertion `no absolute path in body`. |
| Mount a `ServerErrorResponder.php` without `Cache-Control` on `tent_harness` | Assertion `Cache-Control: no-store`. |
| Mount a `ServerErrorResponder.php` which adds a `Set-Cookie` header on `tent_harness` | Assertion `upstream headers absent`. |
| Mount an `OutputGuard.php` which logs the failure at `warn` on `tent_harness` | Assertion on the missing `[ERROR] OutputGuard` line. |
| Mount an `OutputGuard.php` which writes the marker into the error line on `tent_harness` | Assertion `no leak in guard lines`. |
| Mount an `OutputGuard.php` which omits the line number on `tent_harness` | Assertion `guard error line names the error type and file:line`. |
| Mount an `OutputGuard.php` which rewords the ended-early line on `tent_harness` | Assertion `guard error line says the request ended early`, on `swallow`. |
| Mount an `OutputGuard.php` which rewords the failure message `debug` line on `tent_harness_log` | Assertion on the missing `OutputGuard failure message:` line. |
| Mount an `index.php` which leaves state behind after a failed request on `tent_harness` | Assertion `service still healthy after /__harness/fail/exception`. |

The rows below cover the partial responses. Mounted variants follow the same paths, `SmokeOutputMiddleware.php` being under `configuration/`.

| Mutation (override) | Expected failure |
|---------------------|------------------|
| Remove `flush-exception` from `TENT_HARNESS_FAIL` on `tent_harness` | `tent_harness /__harness/fail/flush-exception status 203` (a proxied `404` received). |
| Remove `stream-exception` from `TENT_HARNESS_FAIL` on `tent_harness_dev_guard` | `tent_harness_dev_guard /__harness/fail/stream-exception status 203`. |
| Mount an `OutputGuard.php` which answers the `500` even with the headers sent on `tent_harness` | Assertion `body is exactly what the trigger sent`, on `flush-exception`. |
| Mount an `OutputGuard.php` which rewords `response left as is` on `tent_harness` | Assertion `guard error line names the error type and file:line, response left as is`, on `flush-exception`. |
| Mount an `OutputGuard.php` which rewords the ended-early line only when the headers were sent on `tent_harness` | Assertion `guard error line says the request ended early, response left as is`, on `flush-swallow`. |
| Mount an `OutputGuard.php` which prints an `HTTP/1.1 500` line when the headers were sent on `tent_harness` | Assertion `single status line and header block`, on `flush-exception`. |
| Mount a `SmokeOutputMiddleware.php` which names another family in `X-Tent-Harness-Partial` on `tent_harness` | Assertion `X-Tent-Harness-Partial: flush`, on `flush-exception`. |
| Mount a `SmokeOutputMiddleware.php` whose `stream-` family leaves the buffers open on `tent_harness` | Assertion `body is exactly what the trigger sent`, on `stream-exception` (empty body). |
| Mount a `SmokeOutputMiddleware.php` whose `stream-` family prints the marker after the flush on `tent_harness` | Assertion `no marker in body`, on `stream-exception`. |
| Mount a `SmokeOutputMiddleware.php` whose `flush-` family ends the buffers and echoes before its head on `tent_harness_dev_guard` | `tent_harness_dev_guard /__harness/fail/flush-exception status 203` (`200` received). |
| Mount an `OutputGuard.php` whose failure path never reports the early close (the one of commit `fb1bff5`) on `tent_harness_log` | Assertion `early-close warning on the failure path: one new stderr line: OutputGuard buffer was closed before the response was sent`, on `stream-exception`. |
| Mount an `OutputGuard.php` which suppresses the early close after an out of memory error on `tent_harness_log` | The same assertion, on `stream-oom`. |
| Mount an `OutputGuard.php` whose failure path reports the early close whenever the buffer is gone, whoever ended it, on `tent_harness_log` | Assertion `no early-close warning while the guard's buffer is in place`, on `flush-oom`. |
| Mount an `OutputGuard.php` whose failure path reports the early close with the buffer still in place on `tent_harness_log` | The same assertion, on `flush-exception`. |
| Mount an `OutputGuard.php` which also reports zero discarded bytes on `tent_harness_log` | Assertion `no discard warning after an out of memory error`, on `flush-oom`. |

An image shipping harness code must fail `image no harness code`. Build a throwaway image from the verify tag which copies `SmokeOutputMiddleware.php` into `/var/www/html/configuration/`, tag it `darthjee/tent:<name>-verify-<arch>`, run `make ci-harness VERSION=<name> ARCH=<arch>` and remove it afterwards.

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
