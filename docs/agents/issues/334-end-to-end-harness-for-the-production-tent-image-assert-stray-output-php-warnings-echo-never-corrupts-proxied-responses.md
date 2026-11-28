# Issue: End-to-end harness for the production tent image: assert stray output (PHP warnings, `echo`) never corrupts proxied responses

## Description
`source/source/index.php` builds the response with `RequestProcessor::handleRequest()` and only then calls `send_response()` (`ResponseSender::send()`), the single place where the status and headers are emitted. Anything printed before that point (a PHP notice, warning or deprecation shown by `display_errors`, a stray `echo`, a byte order mark in a configuration file) reaches the SAPI ahead of the headers. The client then receives that text prefixed to the body, the upstream headers are dropped, and the status is forced to 200. A cache proxy that silently rewrites an upstream 404 into a corrupted 200 is worse than one that fails: the caller cannot tell the corrupted response from a valid one, and downstream caches may store the corruption.

Two independent defences now ship in the production `darthjee/tent` image:

- **L1, ini, from [#329](https://github.com/darthjee/tent/issues/329).** `dockerfiles/tent/php/tent.ini` sets `display_errors = Off` and `log_errors = On`, so engine diagnostics go to stderr and never enter the output. L1 does nothing for an `echo`.
- **L2, code, from [#335](https://github.com/darthjee/tent/issues/335).** `OutputGuard` is started first in `index.php`. It opens its own output buffer and drops everything printed before `send_response()`, whatever the ini. `TENT_OUTPUT_GUARD` selects `discard` (the default, silent), `log` (dropped, then a `warn` line with the byte count and a `debug` line with an escaped excerpt), or `off` (no buffer, previous behaviour).

#329 guarded L1 only with a static check, and #335 shipped unit tests only (`OutputGuardTest`). Both explicitly rely on this issue for the end-to-end behaviour. The owner's scope addition on #334 asks for: a middleware or configuration emitting a PHP warning and/or a stray `echo`; upstream status, headers (including repeated `Set-Cookie`) and an unprefixed body under the default `discard`; the `warn` and `debug` lines under `log`; and the previous behaviour reproduced under `off`.

### Current behaviour (reference)

| Location | Behaviour today |
| --- | --- |
| [docker-compose.yml](https://github.com/darthjee/tent/blob/main/docker-compose.yml) | Services are built from the dev image family. The `base` anchor is `image: darthjee/dev_tent` and mounts `./source:/home/app/app`. `tent_app` sets `TENT_OUTPUT_GUARD=off` so warnings stay visible in development. `tent_httpbin` uses `kennethreitz/httpbin` untagged (`latest`). No service references the production `darthjee/tent` image. |
| [dockerfiles/tent/Dockerfile](https://github.com/darthjee/tent/blob/main/dockerfiles/tent/Dockerfile) | `FROM php:8.4-apache`, copies `php/tent.ini` and the Apache confs from the `tent-assets` build context, `USER app`, `CMD ["apache2-foreground"]`. No test surface. |
| [dockerfiles/tent/php/tent.ini](https://github.com/darthjee/tent/blob/main/dockerfiles/tent/php/tent.ini) | `display_errors = Off`, `log_errors = On`, `error_log` deliberately unset so mod_php writes to the Apache error log linked to stderr, plus `upload_max_filesize=20M` and `post_max_size=25M`. |
| [source/source/index.php](https://github.com/darthjee/tent/blob/main/source/source/index.php) | Requires and starts `OutputGuard` before `loader.php`; in a `try`, loads `configuration/configure.php` when it exists, runs `RequestProcessor::handleRequest()`, then `$guard->discard()` and `send_response()`; `discard()` again in `finally`. |
| [source/source/lib/service/OutputGuard.php](https://github.com/darthjee/tent/blob/main/source/source/lib/service/OutputGuard.php) | Modes `discard` / `log` / `off` from `TENT_OUTPUT_GUARD`. In `log`: `Logger::warn("OutputGuard discarded N bytes of stray output before the response was sent")` and `Logger::debug('OutputGuard stray output excerpt: ' . escaped excerpt)`, the excerpt being at most 200 bytes with control characters escaped (`\n`, `\r`, `\t`, `\xNN`). |
| [source/source/lib/log/LoggerInstance.php](https://github.com/darthjee/tent/blob/main/source/source/lib/log/LoggerInstance.php) | Writes with `error_log('[' . strtoupper($level) . '] ' . $message)`, filtered by `LOG_LEVEL` (default `debug`). Same stderr stream as engine diagnostics. |
| [source/source/lib/service/ResponseSender.php](https://github.com/darthjee/tent/blob/main/source/source/lib/service/ResponseSender.php) | Emits every header with `replace = false`, so repeated headers such as several `Set-Cookie` lines all reach the client. |
| [scripts/build_docker_image.sh](https://github.com/darthjee/tent/blob/main/scripts/build_docker_image.sh) | `verify_image()` builds with `--load -t ${IMAGE_NAME}:${version}-verify-${arch}` and calls `check_image()`, which runs the image with `--entrypoint php` and a `-r` script. Apache is never started and no HTTP request is made. |
| [.circleci/config.yml](https://github.com/darthjee/tent/blob/main/.circleci/config.yml) | `unit_test`, `checks`, `dev_*`, then `verify-*` on the `machine` executor for every branch, without Docker Hub login. No job starts the production image as a server. |
| [dockerfiles/dev_tent-base/Dockerfile](https://github.com/darthjee/tent/blob/main/dockerfiles/dev_tent-base/Dockerfile) | `FROM php:8.4-apache`, keeps only the upload limits in `conf.d/tent.ini` and never sets `display_errors`, so it inherits PHP's compiled default (on). Links `/var/www/html` to `/home/app/app/source`. Published as `darthjee/dev_tent-base:0.1.0`. |
| [dockerfiles/dev_tent/Dockerfile](https://github.com/darthjee/tent/blob/main/dockerfiles/dev_tent/Dockerfile) | `FROM darthjee/dev_tent-base:0.1.0` plus `composer install`. Built locally by `base_build`, **not published** and not built by any CI job. |

Related: the `expose_php` / `X-Powered-By` leak ([#336](https://github.com/darthjee/tent/issues/336)) and fatal errors that skip `finally` ([#340](https://github.com/darthjee/tent/issues/340)). Architecture notes: [docs/agents/architecture.md](https://github.com/darthjee/tent/blob/main/docs/agents/architecture.md).

## Problem

Nothing in the repository starts the production image as a server and proxies a real request through it, so neither defence is verified at runtime, on any branch, before or after the multi-arch manifest is published. `verify` proves the ini values, not the behaviour; `OutputGuardTest` proves the class, not the entry point inside Apache and mod_php.

Because the two layers overlap for PHP warnings, a single "the response is clean" assertion cannot tell which one did the work: L1 could silently regress behind L2, or L2 behind L1, and the harness would still pass. Each layer must be shown to protect the response **on its own**, and turning a layer off must visibly bring the corruption back, otherwise the harness is not evidence.

## Expected Behavior
- Through the production image with the default guard, a request whose middleware raises a PHP warning and echoes stray text returns body, headers (including both `Set-Cookie` lines) and status identical to upstream, including for an upstream 404.
- The warning is on the production container's stderr and never on stdout or in the body.
- With `TENT_OUTPUT_GUARD=log`, the response is equally clean and stderr carries the `warn` byte-count line and the escaped `debug` excerpt line.
- With `TENT_OUTPUT_GUARD=off`, the production image reproduces the previous behaviour for the `echo` (prefixed body, forced 200, lost headers), while the warning still stays out of the body.
- With `display_errors` on (`dev_tent-base`), the guard alone keeps the response clean; with the guard off as well, the warning shows in the body and the 404 becomes a 200.
- The harness fails, with a non-zero exit code, when any body, header, status or stderr assertion does not hold, and when either defence is removed.
- No file is added to the production image, and `dockerfiles/tent/Dockerfile` and `source/` are unchanged by this issue.
- The harness runs on every branch as an extra step of `verify-tent-linux`, gating nothing that was not already gated; that job's build-and-check steps are unchanged, and the production image is built once per branch build.

## Solution

Add a black-box harness that consumes the production image as a built artefact and runs a small matrix of Tent services, one per combination of image (L1 on or off) and `TENT_OUTPUT_GUARD` mode (L2), all proxying the same deterministic httpbin requests while a test middleware emits a PHP warning and a stray `echo`. Nothing is added to the image: the harness owns all test code, and the only repository files it introduces are test assets and CI wiring.

### Scope

#### In scope

- New files under `harness/`: `configuration/configure.php`, `configuration/SmokeOutputMiddleware.php` and the orchestrator `run.sh`.
- New Compose services under `profiles: [harness]`: `harness_httpbin`, the five Tent services of the matrix and `harness_client`.
- Pinning `kennethreitz/httpbin` (shared with `tent_httpbin`) and `curlimages/curl` by digest.
- `harness` and `ci-harness` targets in the `Makefile`.
- A conditional "End-to-end harness" step in the existing `verify-tent-linux` job (`machine` executor, amd64), on **branches only**.
- Documentation updates (testing section, and the dev-versus-production divergence so the dev services are not mistaken for a defect).
- A new specialist agent, `harness`, owning `harness/` (see *Ownership*), with `.claude/agents/harness.md`, `.claude/scripts/check_harness.sh`, and `harness/` listed in `docs/agents/folder-structure.md`.

#### Out of scope

- **Fatal errors and uncaught exceptions**, including the 500 path of [#340](https://github.com/darthjee/tent/issues/340). The response is a different failure mode and is not covered.
- **Diagnostic levels other than `E_USER_WARNING`.** Notices and deprecations take the same `display_errors` path, so one warning is sufficient evidence.
- **Stray output from `configure.php`** (a BOM or a blank line around `<?php`). It lands in the same guard buffer after `start()` as the middleware's output, so it is equivalent from the guard's point of view.
- **`OutputGuard` edge reports**: the unknown-`TENT_OUTPUT_GUARD`-value `warn` line and the early-close `warn` line stay covered by `OutputGuardTest` only.
- **Non-`GET` requests and request bodies.** `post_max_size` and `upload_max_filesize` stay covered only by the static `verify` check.
- **The cache path.** The harness rule uses `cache: false`; warnings during a cache hit or write (`FileCacheMiddleware`) are not tested. A cached variant can be a follow-up.
- **Release gating.** The harness does not gate the tag-release pipeline (`release-digest-*` / `release-merge`); the build-and-check steps of the existing `verify` jobs are unchanged.
- **arm64.** The settings and code under test are not architecture-specific; a second run under QEMU adds cost without evidence.
- The `expose_php` / `X-Powered-By` leak ([#336](https://github.com/darthjee/tent/issues/336)), any change to `dockerfiles/tent/Dockerfile` or `source/`, new PHPUnit / Jasmine / dev API tests, and the version bump (separate PR).

### Design

#### The matrix

Every Tent service runs the same rule and the same middleware, emitting both `tent smoke warning` (via `trigger_error(..., E_USER_WARNING)`) and `tent smoke echo\n` (via `echo`). The two strings are distinct on purpose, so that a warning count can never match a log excerpt.

| Service | Image (L1) | `TENT_OUTPUT_GUARD` (L2) | `LOG_LEVEL` | Expected response | Proves |
| --- | --- | --- | --- | --- | --- |
| `tent_harness` | production (`display_errors` Off) | unset → `discard` | `error` | body, headers and status identical to upstream | the shipped default protects the response |
| `tent_harness_log` | production | `log` | `debug` | identical to upstream | `log` mode protects and reports |
| `tent_harness_off` | production | `off` | `error` | body **exactly** `tent smoke echo\n` followed by the upstream body; status 200 even for `/status/404`; upstream `Content-Type` and `Set-Cookie` absent | `off` reproduces the previous behaviour; L1 alone keeps the warning out of the body |
| `tent_harness_dev_off` | `dev_tent-base` (`display_errors` On) | `off` | `error` | body **contains** `tent smoke warning` and `tent smoke echo`; status 200 for `/status/404` | the ini divergence is real (negative control) |
| `tent_harness_dev_guard` | `dev_tent-base` | unset → `discard` | `error` | identical to upstream | L2 alone protects the response with `display_errors` on |

Removing either layer turns at least one row red: L1 regressing makes `tent_harness_off` show warning text in the body; L2 regressing makes `tent_harness_dev_guard` corrupt; and normalising the dev image's ini makes `tent_harness_dev_off` lose the warning.

#### Compose services

```yaml
x-httpbin-image: &httpbin_image kennethreitz/httpbin@sha256:<digest latest resolves to today>

x-harness-prod: &harness_prod
  image: darthjee/tent:${TENT_HARNESS_VERSION:-unset}-verify-${TENT_HARNESS_ARCH:-unset}
  pull_policy: never
  profiles: [harness]
  depends_on: [harness_httpbin]
  volumes:
    - ./harness/configuration:/var/www/html/configuration/
  links:
    - harness_httpbin:httpbin

x-harness-dev: &harness_dev
  image: darthjee/dev_tent-base:0.1.0
  profiles: [harness]
  depends_on: [harness_httpbin]
  volumes:
    - ./source:/home/app/app
    - ./harness/configuration:/home/app/app/source/configuration/
  links:
    - harness_httpbin:httpbin

services:
  # existing service, now pinned through the shared anchor
  tent_httpbin:
    image: *httpbin_image
    # env_file, container_name and ports unchanged

  harness_httpbin:
    image: *httpbin_image
    profiles: [harness]

  tent_harness:
    <<: *harness_prod
    environment: { LOG_LEVEL: error, TENT_HARNESS_EMIT: "warning,echo" }

  tent_harness_log:
    <<: *harness_prod
    environment: { LOG_LEVEL: debug, TENT_OUTPUT_GUARD: "log", TENT_HARNESS_EMIT: "warning,echo" }

  tent_harness_off:
    <<: *harness_prod
    environment: { LOG_LEVEL: error, TENT_OUTPUT_GUARD: "off", TENT_HARNESS_EMIT: "warning,echo" }

  tent_harness_dev_off:
    <<: *harness_dev
    environment: { LOG_LEVEL: error, TENT_OUTPUT_GUARD: "off", TENT_HARNESS_EMIT: "warning,echo" }

  tent_harness_dev_guard:
    <<: *harness_dev
    environment: { LOG_LEVEL: error, TENT_HARNESS_EMIT: "warning,echo" }

  harness_client:
    image: curlimages/curl:<version>@sha256:<digest>
    profiles: [harness]
    links:
      - harness_httpbin:httpbin
      - tent_harness:tent_harness
      - tent_harness_log:tent_harness_log
      - tent_harness_off:tent_harness_off
      - tent_harness_dev_off:tent_harness_dev_off
      - tent_harness_dev_guard:tent_harness_dev_guard
```

None of the harness services publishes a port, sets a `container_name` or uses `env_file`. Every request travels over the Compose network of the run's own project (see *Execution model*). The `x-httpbin-image` extension field keeps the httpbin image and digest in one place; a YAML merge of `tent_httpbin` would not work, because merge keys cannot drop its `ports`, `container_name` and `env_file`.

The dev services use the published `darthjee/dev_tent-base`, not `darthjee/dev_tent`: the latter is only built locally by `base_build` and does not exist in the CI job. `dev_tent-base` is where the `display_errors` divergence comes from; `dev_tent` only adds the composer vendor directory, which the manual loader does not need at runtime.

#### Configuration and middleware

The configuration mounted in every Tent service:

```php
<?php

require_once __DIR__ . '/SmokeOutputMiddleware.php';

Configuration::buildRule([
    'handler' => [
        'type'  => 'default_proxy',
        'host'  => 'http://httpbin:80',
        'cache' => false,
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/', 'type' => 'begins_with'],
    ],
    'prependMiddlewares' => [
        ['class' => 'Harness\SmokeOutputMiddleware'],
    ],
]);
```

`Harness\SmokeOutputMiddleware` extends `Tent\Middlewares\Middleware`. Its `processRequest()` reads `TENT_HARNESS_EMIT`, a comma-separated list of `warning` and `echo`, and for each item calls `trigger_error('tent smoke warning', E_USER_WARNING)` or `echo "tent smoke echo\n"`. Unset or empty emits nothing, which is what the mutation checks use. It is registered through `prependMiddlewares`, so it runs before the handler and therefore before `send_response()`, the only placement that reproduces the corruption. Printing directly is documented as unsupported in [docs/creating-middlewares.md](https://github.com/darthjee/tent/blob/main/docs/creating-middlewares.md#output); this middleware **deliberately breaks** that contract, which is the point of the test.

#### Execution model

The harness is split into a host-side orchestrator and a containerised HTTP client:

- `harness/run.sh` runs on the host, invoked by `make harness` / `make ci-harness`. Its only dependency is `docker compose`. Every Compose call uses a **unique project name for this run** and the harness profile: `docker compose -p "tent-harness-$$" --profile harness ...` (shown below as `$COMPOSE`). It brings the services up with `$COMPOSE up -d`, drives every HTTP request, collects logs without following (no `-f`), and always cleans up on exit.
- Every HTTP request (readiness polls, the upstream reference fetch, the request through Tent) is issued with `$COMPOSE run --rm -T harness_client curl -sS ...` against `http://httpbin/...` or `http://<tent service>/...`. The body goes to stdout and the headers (with the status line) to a separate stream (e.g. `-D /dev/stderr`); the orchestrator captures both into temporary files and compares them with `cmp` / `diff`.
- Using the same client image for the upstream reference and for the Tent request guarantees both sides are fetched with identical request headers.
- No host `curl`, no published ports and no Docker socket mounted into any container.

Teardown is scoped by construction:

- The run owns its whole Compose project (`harness_httpbin`, the five Tent services and any `harness_client` containers) on a network of its own. On every exit path (success, assertion failure, readiness timeout, interrupt), a `trap` runs `$COMPOSE down -v --remove-orphans`, which removes only that project.
- The developer's stack (`tent_app`, `tent_tests`, `tent_httpbin`, …) belongs to the default project and is never started, reused or stopped by the harness.
- Logs are collected for the failure dump *before* the project is taken down.

Rejected alternatives:

- **Everything on the host through published ports**: requires `curl` on the host, introduces port collisions, and bypasses the "every command through Docker Compose" convention.
- **Everything inside a runner container**: the stderr assertion would need `/var/run/docker.sock` and a Docker CLI inside the runner, which is heavyweight and a security smell for a test.
- **Choosing what to emit through a request header** instead of `TENT_HARNESS_EMIT`: the header would be forwarded upstream, coupling the request under test to the test itself.
- **A single positive service plus a single negative control** (the earlier draft): it cannot attribute a clean response to L1 or L2 once both ship.

#### Request set

Fixed to deterministic httpbin endpoints: `/json`, `/html`, `/robots.txt`, `/status/404` and `/response-headers?Set-Cookie=a%3D1&Set-Cookie=b%3D2` (two `Set-Cookie` lines and a deterministic JSON body; the query string is forwarded by `default_proxy`, and `Set-Cookie` is only excluded from cache storage, which is off). Echo endpoints (`/get`, `/headers`, `/anything`) are excluded because they reflect `Host` and `origin`, which legitimately differ between the direct and the proxied fetch. Random endpoints (`/uuid`, `/bytes/n`) are excluded for obvious reasons. Requests are made without `--compressed`, so httpbin never gzips.

#### Header comparison rule

"Headers preserved" is defined by an explicit list kept in the script:

- **Compared**: the status code, `Content-Type`, `Content-Length`, `Set-Cookie`, and httpbin-specific headers such as `Access-Control-Allow-Origin` / `Access-Control-Allow-Credentials`. Headers are compared as **the ordered list of values for each name**, so a response keeping only the last `Set-Cookie` fails.
- **Ignored**: `Date`, `Server`, `Connection`, `Keep-Alive`, `Transfer-Encoding` and `X-Powered-By` ([#336](https://github.com/darthjee/tent/issues/336)'s concern). These legitimately differ between the upstream and the proxy.
- Any header present upstream and not in the ignore list must be present, with the same values in the same order, in the Tent response.

#### Assertions

1. **Image under test.** The production services use the exact tag `verify_image()` produced: `${IMAGE_NAME}:${version}-verify-${arch}`. The harness never builds an image of its own, so it cannot test a different artefact.
2. **Upstream reference.** For every request, the harness fetches the upstream body and headers from `http://httpbin/` through `harness_client` and compares them with what each Tent service returned. The expected payload is never hardcoded, so an httpbin upgrade does not break the harness.
3. **Clean services** (`tent_harness`, `tent_harness_log`, `tent_harness_dev_guard`), for every request: (a) byte-identical body; (b) headers per the comparison rule; (c) status equal to upstream, including 404.
4. **`tent_harness_off`**, for every request: the body is byte-identical to `tent smoke echo\n` followed by the upstream body. In particular it contains no `tent smoke warning`, which proves L1 alone. The status is 200 (also for `/status/404`), and the upstream `Content-Type` and `Set-Cookie` lines are absent. This is the previous behaviour.
5. **`tent_harness_dev_off`**, for every request: the body contains both `tent smoke warning` and `tent smoke echo`, and `/status/404` comes back as 200. Only containment is asserted, since the warning's HTML formatting and the follow-up "headers already sent" warnings are PHP's, not Tent's.
6. **Stderr, production services.** Stderr only is read, via `docker logs "$($COMPOSE ps -q <service>)" 2>&1 >/dev/null`. `docker compose logs` merges stdout, where the Apache access log goes, so it is not used. The number of `tent smoke warning` lines is counted immediately before and after each request and must increase by exactly one; the string must be absent from stdout. This proves the diagnostic was relocated to stderr, not discarded. On `tent_harness_off`, extra "headers already sent" warnings may also appear on stderr; they do not affect the count.
7. **Stderr, `tent_harness_log`**, per request, in addition to (6): exactly one new `[WARN] OutputGuard discarded 16 bytes of stray output before the response was sent` line, and exactly one new `[DEBUG] OutputGuard stray output excerpt: tent smoke echo\n` line, where `\n` is the literal two characters and the line is a single log line. The byte count of 16 is the echo alone, so a warning leaking into the buffer would raise it, which is a second proof of L1. The escaped excerpt proves log-line forging is blocked.
8. **Stderr, `tent_harness`**: no `OutputGuard` line at all (`discard` is silent).
9. **No stderr assertion on the dev services.** `log_errors` is not configured in `dev_tent-base`, so its stderr is not part of the contract.
10. **Readiness** is established by polling with a bounded timeout. First `http://httpbin/status/204` must answer 204. Then each Tent service is polled on `/status/204`: guarded services (`discard`, `log`) must answer 204; `tent_harness_off` must answer 200 with a body starting with `tent smoke echo` (its warning goes to stderr), and `tent_harness_dev_off` must answer 200 with a body containing `tent smoke warning` (with `display_errors` on, the warning is printed before the echo). Either result proves Apache, PHP, the harness rule and the middleware are all live. No fixed sleep is used anywhere.
11. **Failure evidence.** Any assertion failure exits non-zero, dumps the service name, the request, the received body and headers, and the full stderr of the failing container to the job output, then stops. No artefacts are uploaded.

### Ownership

`harness/` is a new root folder, owned by a **new dedicated specialist agent, `harness`**, the home for this end-to-end suite and any future one.

- **`.claude/agents/harness.md`** follows the shape of the existing agents (frontmatter `name` / `description` / `tools`, then *Your scope*, *Stack*, *Commands*, *Conventions*). Its description must make it selectable for "any task involving `harness/`, the end-to-end harness, or runtime verification of the production image".
- **Scope:** `harness/` only (`run.sh`, `configuration/`). It must not touch `source/`, `dev/` or `dockerfiles/`; in particular it must never move harness code into an image build context (see *Security*).
- **Files it relies on but does not own:** the harness-profile services in `docker-compose.yml` and the `harness` / `ci-harness` Makefile targets stay with `infra`, which owns those files; the CircleCI step and the documentation updates stay with `architect`. The harness agent's doc must name these hand-offs explicitly.
- **`.claude/scripts/check_harness.sh`** follows the existing `check_<agent>.sh` pattern (`set -euo pipefail`, `set -x`). It builds the production image for the host architecture (`make ci-verify-tent ARCH=<host arch>`) and runs `make harness` with the matching `TENT_HARNESS_ARCH`, so a dispatched agent can verify its own change.
- **`docs/agents/folder-structure.md`** gains a `harness/` row and section.

### Design decisions

| Decision | Choice | Rationale |
| --- | --- | --- |
| Relationship with production | Test only. The harness treats the image as a black box and nothing changes inside it | #329 and #335 already fixed the behaviour. Adding a smoke endpoint to the image would widen the production attack surface to make a test possible. |
| Where the harness lives | `harness/` at the repository root, versioned | `docker_volumes/configuration/` is documented as not version-controlled. The harness configuration has to be reviewable and diffable like code. |
| Who owns `harness/` | A new `harness` specialist agent; `infra` keeps Compose and Makefile, `architect` keeps CI and docs | The harness mixes shell, Compose and a Tent middleware and fits no existing scope cleanly; a dedicated agent gives future end-to-end suites a home without widening `infra` or `tent`. |
| Coverage shape | Five-service matrix: image (L1) × `TENT_OUTPUT_GUARD` (L2) | Both layers protect against warnings; only a matrix proves each one independently and shows that turning it off brings the corruption back. |
| Stray output sources | One middleware emitting both a warning and an `echo`, selected by `TENT_HARNESS_EMIT` per service | The `echo` is caught by L2 only, the warning by both, so the pair separates the layers. Per-service env vars keep the request under test uncoupled from the test. |
| Execution vehicle | New services in `docker-compose.yml`, under `profiles: [harness]` | The repository mandates Docker Compose for every command. The profile keeps a bare `docker compose up` and every existing Makefile target from starting the harness. A separate overlay file was rejected as a second file to keep in sync. |
| Upstream and isolation | A dedicated `harness_httpbin` sharing the pinned image through an `x-` anchor, a unique Compose project per run, no `container_name` | Reusing `tent_httpbin` collides across parallel checkouts (fixed names, separate networks). Isolation also reduces teardown to a single `down`. Costs one extra httpbin container per run. |
| Images under test | Production: the local `darthjee/tent:<version>-verify-<arch>` built by `verify_image()`. Dev: the published `darthjee/dev_tent-base:0.1.0` | The harness must test the exact bytes about to be pushed. `dev_tent` is not published and not built in CI; `dev_tent-base` carries the ini divergence. |
| CI entry point | Conditional step in `verify-tent-linux` (`when: target == tent && arch == amd64`), after the build-and-check step | Reuses the image already loaded, so no second `machine`-executor build without layer cache. CircleCI names the failing step, so the signal stays readable. |
| Where assertions run | Host orchestrator using only `docker compose`; HTTP via a containerised `harness_client` | No host dependency beyond Docker, no published ports, no Docker socket in a container. |
| Expected body source | Fetched live from `harness_httpbin`, never hardcoded | Removes a coupling to httpbin's payload and makes the comparison a real invariant. |
| `LOG_LEVEL` | `error` everywhere except `tent_harness_log` (`debug`) | Keeps Tent's own lines off stderr where they are not under test; the log service needs `debug` for the excerpt, and the distinct smoke strings keep the counts unambiguous. |
| Waiting for readiness | HTTP polling with a bounded timeout, per-mode expectation | Fixed sleeps are the standard source of flake in image-level tests. |
| Failure evidence | Non-zero exit plus body, headers and container stderr in the job log | The failure is legible where the developer already looks. |
| Cache in the harness rule | Disabled | Keeps the byte comparison meaningful, keeps `Set-Cookie` in the response, and avoids a writable path for `USER app`. |

### Edge cases

- The dev services cannot be a pure black box: they receive Tent through the `./source:/home/app/app` volume, so they run the checked-out source. They prove the ini divergence and the guard's independence from it, and their failure messages must say so rather than pretending to test a dev image's contents.
- The dev services mount `harness/configuration` in place of `docker_volumes/configuration`, so they never inherit rules defined for interactive development.
- The harness publishes no port and never talks to `localhost`, so a busy host port cannot make it compare against a foreign server. A running dev stack, in this checkout or another, does not interfere.
- Two checkouts, or two runs in the same checkout, may run `make harness` concurrently: no fixed container name is used, and each run's project name is unique.
- `/status/404` is included on purpose. Restricting the assertions to 2xx would let the corrupted-200 case, the actual damage, pass.
- If Apache fails to start, the readiness poll times out and the harness prints the container log. That path must not be reported as a body mismatch.
- If the `-verify-<arch>` tag does not exist locally, the harness must not pull or test anything else: `pull_policy: never` is set on the production services, and `run.sh` checks `docker image inspect` up front, failing with an explicit "run `make ci-verify-tent` first" message.
- The production image runs as `USER app` (uid 1000), so the mounted `harness/configuration` must be world-readable. An unreadable or unloaded `configure.php` yields no rule and Tent's own 404; the readiness poll detects this and fails with "harness configuration not loaded".
- In `log` mode the excerpt may hold sensitive data; here it is the fixed smoke string only.
- A consumer-supplied `conf.d` drop-in setting `display_errors = On`, or `TENT_OUTPUT_GUARD=off` in production, are exactly what the matrix rows simulate; they are not supported configurations.

### Backward compatibility

- **Image consumers:** no change. Nothing is added to `darthjee/tent`, and `dockerfiles/tent/Dockerfile` is untouched.
- **Existing Compose usage:** unchanged. Every harness service is in the `harness` profile, so `docker compose up` / `down` without a profile, `make dev-up`, `make tests`, `make dev` and `make dev-api` neither start nor need the harness services, and never fail on the missing `-verify-amd64` tag. `run.sh` always passes `--profile harness` explicitly instead of relying on Compose's implicit activation of an explicitly targeted service.
- **`tent_httpbin` pin:** pinned to the digest `kennethreitz/httpbin:latest` resolves to at the time of the change. Use the repository/index digest, not a platform-specific one. `tent_tests`, `tent_app` and the existing specs see exactly the image they use today, and Apple-silicon developers keep the same emulation.
- **Parallel checkouts:** a developer's running stack, or another checkout's harness, is never touched.
- **Makefile:** `harness` and `ci-harness` are new targets added to `.PHONY`; no existing target changes.
- **CI:** only `verify` with `target == tent && arch == amd64` gains a step. The base and tent-test verify jobs, arm64, and the release pipeline are unchanged.
- **Versioning:** the image does not change, so the harness needs no version bump of its own (the usual separate bump PR still applies to the release).

### Performance and security

#### Performance

- **One build per branch.** The harness runs as a step of `verify-tent-linux` against the image that job already loaded. A dedicated job was rejected: the `machine` executor has no layer cache, so it would rebuild the production image from scratch on every branch.
- **Bounded runtime.** Every wait is bounded. Each readiness poll gives up after a timeout, 60 s by default and overridable (e.g. `TENT_HARNESS_READY_TIMEOUT`). The CircleCI step also sets `no_output_timeout`, so a hung Apache fails fast instead of holding a `machine` slot.
- **Matrix cost.** Five Apache containers plus one httpbin start in parallel with `up -d`; 5 requests × (1 upstream + 5 services) plus readiness polls are about 35–45 `harness_client` runs at ~0.5 s each. That is accepted; a long-lived client container is not worth the complexity.

#### Security

- **The harness never enters the image.** The production build contexts are `source` and `tent-assets=dockerfiles/tent`. `harness/` lives at the repository root, outside both, so `SmokeOutputMiddleware` cannot be copied into `darthjee/tent`. This is an invariant: the harness must not be moved under `source/` or `dockerfiles/tent/`.
- **Pinned by digest.** `kennethreitz/httpbin` (today untagged) and `curlimages/curl` are pinned as `image:<tag>@sha256:<digest>`. Both sides of a byte-for-byte comparison must be reproducible, and an unpinned upstream is a supply-chain risk. `darthjee/dev_tent-base` stays on its versioned tag, as everywhere else in the repository.
- **No credentials.** The harness step runs without `docker_login`, like the rest of `verify`, so branch builds (including forked PRs) never need the Docker Hub secrets. Anonymous pull rate limits are an accepted risk; authenticated pulls become a follow-up if they cause flakes.
- **Failure dumps are safe to print.** They contain only httpbin payloads and the fixed smoke strings. The harness services must not use `env_file: .env`, which carries the dev MySQL credentials.
- **No new attack surface.** No Docker socket in any container, no published port, teardown scoped to the run's own project.

### Implementation notes

- Add `harness/configuration/configure.php`, `harness/configuration/SmokeOutputMiddleware.php` and `harness/run.sh`. The middleware must be `require_once`d explicitly; there is no runtime PSR-4 autoload, so a missing `require_once` is the classic class-not-found failure.
- The production image serves `/var/www/html/configuration/configure.php`; `dev_tent-base` serves `/home/app/app/source/configuration/configure.php` through its `/var/www/html` link. The two mount targets follow from that, not from preference.
- Add `harness` and `ci-harness` targets to the `Makefile`, following the existing `ci-*` naming, so CI and a developer run the same command. The default `TENT_HARNESS_VERSION` should come from the Makefile's `VERSION` (passed through the environment) rather than being duplicated, so a version bump does not have to touch `docker-compose.yml`: the Compose fallback is the literal `unset`, a tag that never exists, because `scripts/bump_version.sh` only rewrites the Makefile and a `${VAR:?}` guard would break every other `docker compose` command.
- The harness step lives in the `verify` job definition, guarded by a `when` condition on `target == tent` and `arch == amd64`, and runs `make ci-harness` after `make ci-verify-<< parameters.target >>`. Confirm that Docker Compose v2 is available on `ubuntu-2204:current`; if it is not, install it in the step.
- The step must run in the same job as the build, since the `-verify-<arch>` tag is local and not shared between jobs.
- `depends_on` orders startup but does not wait for readiness; the polling in `run.sh` is what makes the ordering reliable.
- The harness must not use an unbounded `docker compose logs -f`; it collects logs for the specific service and detaches.
- No PHPUnit spec is required: there is no production PHP class change. The harness is shell plus Compose, and the repository has no shell test framework to extend.
- Documentation to update in the same PR family: the testing section of the dev application doc, so the harness is discoverable, and the image section describing the dev-versus-production divergence, so the dev services are not mistaken for a defect.
- Version bump follows in a separate PR, as usual.

### Testing

- `harness/run.sh` is the test. Its assertions (see *Assertions*) are the specification.
- The harness must be mutation-checked once, manually, and the procedure recorded:
  - mount a `conf.d` drop-in setting `display_errors = On` into `tent_harness_off`, and confirm the harness exits non-zero (L1 regression detected);
  - set `TENT_HARNESS_EMIT=` (empty) on `tent_harness_dev_off`, and confirm the negative control fails (the inverted assertion is not vacuous).
- Run the harness locally with `make harness` against a locally built `-verify-<arch>` tag before wiring the CI step, to separate build problems from assertion problems.
- No new PHPUnit suite, Jasmine spec or dev API test is added; the existing `unit_test`, `checks` and `dev_*` jobs keep their current scope.

## Benefits

- Both stray-output defences (#329's ini, #335's `OutputGuard`) are verified at runtime against the exact image about to be pushed, each one independently, on every branch.
- A regression of either layer, or a normalisation of the dev image's ini, turns the build red instead of silently shipping corrupted responses.
- The harness adds no code or surface to the production image, runs isolated from developers' stacks and from parallel checkouts, and costs no extra image build.
