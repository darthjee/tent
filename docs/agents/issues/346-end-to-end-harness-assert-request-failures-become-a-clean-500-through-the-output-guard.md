# Issue: End-to-end harness: assert request failures become a clean 500 through the output guard

## Description

`#340` moves the failure handling of a request into `OutputGuard`'s shutdown handler: `source/source/index.php` no longer wraps the request in `try`/`finally`, a completion-based shutdown handler drains the buffer, `Tent\Service\ServerErrorResponder` emits `500` / `text/plain` / `Cache-Control: no-store` / `Internal Server Error` after `header_remove()`, the guard forces `display_errors = 0` (which turns `log_errors` on) and the failure is logged (error type and `file:line` at `error`, the escaped message at `debug`).

That promise cannot be proven by the existing tests. A real engine fatal, an out-of-memory, an uncaught exception reaching PHP's top level and `header()`/`http_response_code()` do not exist under the CLI: the PHPUnit suite only exercises the decision logic, never the wire. As `#334` did for `#335`, this issue verifies the behaviour end to end against the production `darthjee/tent` image and the `dev_tent-base` image, which is the only place where the SAPI, the ini files and Apache's stderr are real.

### Current behaviour (reference)

| Location | Behaviour today |
|---|---|
| [harness/configuration/SmokeOutputMiddleware.php](https://github.com/darthjee/tent/blob/main/harness/configuration/SmokeOutputMiddleware.php) | `processRequest()` splits `TENT_HARNESS_EMIT` on commas and handles only `warning` (`trigger_error(..., E_USER_WARNING)`) and `echo` (16 bytes, `tent smoke echo\n`). Unset, empty and unknown items emit nothing. |
| [harness/configuration/configure.php](https://github.com/darthjee/tent/blob/main/harness/configuration/configure.php) | Registers one `default_proxy` rule to `http://httpbin:80` for `GET` with `begins_with` `/`, `cache: false`, with `Harness\SmokeOutputMiddleware` in `prependMiddlewares`. It requires the middleware explicitly, because harness classes have no autoloader. It must stay free of output of its own. |
| [harness/run.sh](https://github.com/darthjee/tent/blob/main/harness/run.sh) | Iterates `REQUEST_PATHS` (`/json`, `/html`, `/robots.txt`, `/status/404`, `/response-headers?Set-Cookie=...`), fetches an upstream reference from `harness_httpbin` and then checks every service in `TENT_SERVICES`, printing `PASS <service> <path> <check>` and stopping at the first failure with a `FAIL` line, the diff, the received headers and body and the container's stderr. `CLEAN_SERVICES="tent_harness tent_harness_log tent_harness_dev_guard"` gets `check_clean_response` (byte-identical body, status and headers to upstream); `tent_harness_off` and `tent_harness_dev_off` get `check_corrupted_response`, which asserts containment only. |
| [docker-compose.yml](https://github.com/darthjee/tent/blob/main/docker-compose.yml) | Five harness Tent services: `tent_harness` (`LOG_LEVEL: error`, guard unset), `tent_harness_log` (`LOG_LEVEL: debug`, `TENT_OUTPUT_GUARD: "log"`), `tent_harness_off` (`LOG_LEVEL: warn`, `TENT_OUTPUT_GUARD: "off"`), `tent_harness_dev_off` and `tent_harness_dev_guard` on `dev_tent-base`. `harness_client` declares an explicit `links:` list for every one of them. All share `./harness/configuration:/var/www/html/configuration/` (production) or `.../source/configuration/` (dev). |
| [Makefile](https://github.com/darthjee/tent/blob/main/Makefile) | `make harness ARCH=...` runs `ci-verify-tent` then `ci-harness`; `make ci-harness` executes `./harness/run.sh` with `TENT_HARNESS_VERSION` and `TENT_HARNESS_ARCH`. |
| [source/source/index.php](https://github.com/darthjee/tent/blob/main/source/source/index.php) | Requires `ServerErrorResponder` and `OutputGuard` before `loader.php`, starts the guard, loads the rules from `docker_volumes/configuration/` (mounted from `harness/configuration/` in the harness) and calls `RequestProcessor::handleRequest()`. Per [Runtime Flow](https://github.com/darthjee/tent/blob/main/docs/agents/flow.md) it has no `try`/`finally` after `#340`. |
| [docs/agents/dev-app.md](https://github.com/darthjee/tent/blob/main/docs/agents/dev-app.md) | Documents the harness service matrix, the `make harness` / `make ci-harness` commands and the "a harness which cannot fail proves nothing" mutation table. |
| [docs/agents/architecture.md](https://github.com/darthjee/tent/blob/main/docs/agents/architecture.md) | Documents `LOG_LEVEL` (`debug`, `info`, `warn`, `error`; default `debug`) and the `[status] - reason` debug messages. |

## Problem

Today the harness can only emit stray output. `TENT_HARNESS_EMIT` accepts `warning` and `echo` (`harness/configuration/SmokeOutputMiddleware.php`), and every service in the harness profile is configured with `TENT_HARNESS_EMIT: "warning,echo"` (`docker-compose.yml`). There is no trigger for an exception, a fatal, an OOM, a swallowed exception or an `exit()`, so the 500 path of `#340` is never executed by `make harness`.

## Expected Behavior

- `tent_harness` (guard `discard`) and `tent_harness_log` (guard `log`): every trigger answers `500`, body byte-identical to the responder's fixture, `Content-Type: text/plain`, `Cache-Control: no-store`, and no upstream header (`Set-Cookie`, upstream `Content-Length`, upstream `Content-Type`). The marker string, absolute paths, stack traces and `Fatal error` never appear in the body.
- `tent_harness` and `tent_harness_log` stderr: exactly one guard error-level line per failed request, never carrying the marker. For `exception`, `error`, `fatal` and `oom` it carries the error type and `file:line`; for `swallow` and `exit` it is the exact `request ended before the response was sent; answered 500` line. In `tent_harness_log` (`LOG_LEVEL: debug`) the debug lines listed in [Trigger steps](#trigger-steps-decided) appear as well. No `ResponseSender` "headers already sent" warning on any failed request.
- `tent_harness_dev_guard` (dev image, `display_errors` on, guard active): the same clean 500 for every trigger, `oom` and `exception` included. This is the configuration that leaked before `#340`.
- `tent_harness_off` and `tent_harness_dev_off`: negative controls. Raw PHP behaviour is preserved, asserted by containment in the same spirit as the existing `check_corrupted_response`; on the dev image the diagnostic text is in the body.
- A successful request through each service is unchanged: the six existing checks keep passing, including the byte-identical body and header comparison against upstream.
- The harness exits non-zero if any of the above regresses, proven by the mutation table.

## Solution

Extend the harness with failure triggers selectable per request, and extend `harness/run.sh` with the assertions below. No production file changes: everything lands in `harness/`.

```text
TENT_HARNESS_EMIT=<comma separated items>   # existing variable, unchanged
  items:     warning | echo                  # fired on every request

TENT_HARNESS_FAIL=<comma separated items>   # new variable: per-service allowlist
  items:     exception | error | fatal | oom | swallow | exit

GET /__harness/fail/<trigger>                # the request picks the trigger
  fires <trigger> only if it is listed in TENT_HARNESS_FAIL
```

### Semantics

1. **Selection (decided): the path picks the trigger and a per-service env var allows it.**
   - `TENT_HARNESS_EMIT` keeps its exact meaning: `warning` and `echo`, fired on every request; unset, empty and unknown items emit nothing.
   - A new variable, `TENT_HARNESS_FAIL`, lists the failure triggers a service allows, comma separated. Unset or empty means none, and unknown items are ignored.
   - On `GET /__harness/fail/<trigger>`, the middleware fires `<trigger>` only if it is listed in `TENT_HARNESS_FAIL`. Otherwise it does nothing and the request is proxied like any other, so httpbin answers `404`. A disabled or missing trigger therefore shows up in `run.sh` as the `status 500` check failing with a `404`, which is what the "disable the trigger" mutation relies on.
   - Order within a request: the `TENT_HARNESS_EMIT` stray output first, then the failure. Every failure path therefore also proves that stray output buffered before the crash is dropped, with no extra configuration.
   - Path format: the `/__harness/` prefix cannot collide with any httpbin route, and it still matches the existing `begins_with /` GET rule, so `configure.php` needs no new rule. `<trigger>` is the last path segment, matched exactly. A query string is ignored.
   - Allocation: `TENT_HARNESS_FAIL: "exception,error,fatal,oom,swallow,exit"` on `tent_harness`, `tent_harness_log`, `tent_harness_dev_guard` and `tent_harness_dev_off`. `tent_harness_off` gets `TENT_HARNESS_FAIL: "exception"` only, which makes it the gating-check target (see 6). `fatal` and `oom` are safe on every service because each trigger sets its own per-request limit (see 5).
   - Rejected alternatives:
     - Path only: no way to prove that a trigger can be refused, and no way to disable one per service for the mutation table.
     - Reusing `TENT_HARNESS_EMIT` as the allowlist: one variable would mix items that always fire with items that are only armed, waiting for a path.
     - Env only: would need one service per trigger.
2. Each trigger produces exactly one failure, at the top level of the request, after the middleware has run and before any response bytes leave `ResponseSender`. The exact steps, the expected `error_get_last()`, the guard's log line and the marker / leak token of each trigger are pinned in [Trigger steps](#trigger-steps-decided).
3. The per-request selector is the `/__harness/fail/<trigger>` path (see 1), recognised by the middleware before the proxy handler runs, so the middleware decides the trigger from the request it already receives. The trigger is not read from the query string or from a header: a query string would collide with the proxied query assertions (`/response-headers?...`), and a header would not be visible in a `FAIL` line.
4. The request still reaches the upstream when it should: the trigger runs in `processRequest()`, so the proxy handler is reached only for `warning` and `echo`. Every failure trigger terminates the request before the handler forwards anything.
5. **Limits (decided): applied inside the trigger, for the current request only.** There is no dedicated limited service, there are no env vars for the limits, and `configure.php` is untouched.

   ```php
   } elseif ($item === 'fatal') {
       set_time_limit(1);
       while (true) {}                       // CPU busy loop, ~1 s
   } elseif ($item === 'oom') {
       ini_set('memory_limit', (string) (memory_get_usage(true) + 8 * 1024 * 1024));
       $s = '';
       while (true) { $s .= str_repeat('x', 1024 * 1024); }
   }
   ```

   - `set_time_limit()` resets the CPU-time budget of the current request. `memory_limit` is `PHP_INI_ALL`, so it can be lowered mid-request as long as the new value is above current usage. Making it relative (+8 MiB over `memory_get_usage(true)`) guarantees that, and the guard's `RESERVE_BYTES` is already counted in that usage, so the failure path keeps its headroom.
   - mod_php restores both values at request shutdown. The follow-up `/json` check on the same worker (see 6) proves that the limits do not leak into the next request.
   - Consequence: `fatal` and `oom` run on every service, `tent_harness_dev_guard` included, which covers the Expected requirement of `oom` on the dev image without a second limited service.
   - Cost: about 1 s of CPU per `fatal` request, per service where it is allowed, so a few seconds per run. Bounds: the `fatal` request is bounded by `set_time_limit(1)`, and `run.sh`'s curl `--max-time` is the backstop. `TENT_HARNESS_READY_TIMEOUT` stays the only readiness bound.
   - Rejected alternative: dedicated `tent_harness_limits` / `tent_harness_dev_limits` services with `TENT_HARNESS_MEMORY_LIMIT` / `TENT_HARNESS_TIME_LIMIT` read in `configure.php`. It costs two more services and two more `links:` entries, and puts logic in `configure.php`. The only thing it adds is exercising a limit that comes from ini configuration, which the guard cannot tell apart: it sees the same `E_ERROR` either way.
6. `harness/run.sh` learns the failure paths, asserting the clean 500 on the guard-active services and the raw behaviour on the negative controls. **Reference fetch (decided):** failure paths get **no** upstream reference.
   - httpbin can only answer `404` for `/__harness/fail/<trigger>`, so that reference would prove nothing about whether the request was well formed.
   - Failure paths live in a new `FAILURE_PATHS` list with their own loop. `REQUEST_PATHS` and its reference fetch stay untouched, which protects the six existing checks.
   - The expected value for a failure path is the responder fixture.
   - Well-formedness is proven by the follow-up request instead. After each failure path, the "next request on the same worker" check proxies `/json` and compares it byte for byte with its own upstream reference. This shows the service still forwards well-formed requests and that the failure left no state behind.
   - **Gating check:** on `tent_harness_off` (`TENT_HARNESS_FAIL: "exception"`), `/__harness/fail/fatal` must be proxied as httpbin's `404`. This is the only place where the httpbin `404` is the meaningful reference. It proves the `TENT_HARNESS_FAIL` allowlist refuses triggers that are not listed.
   - Rejected alternative: keep the reference fetch and assert it is a `404`. It adds a round trip per path and proves nothing the gating check does not.

### Trigger steps (decided)

All triggers share one constant, `SmokeOutputMiddleware::MARKER = 'tent-harness-marker-5e1f'`. Each trigger runs after the `TENT_HARNESS_EMIT` stray output of the same request.

| Trigger | Steps | `error_get_last()` at shutdown | Guard error-level line | Marker / leak token |
|---|---|---|---|---|
| `exception` | `throw new \RuntimeException(MARKER)` | `E_ERROR`, `Uncaught RuntimeException: tent-harness-marker-...` | `OutputGuard request failed: <type> in <file:line>; answered 500` | marker, present only in the `OutputGuard failure message:` debug line |
| `error` | `new \Harness\DoesNotExist()` | `E_ERROR`, `Uncaught Error: Class "Harness\DoesNotExist" not found` | same as `exception` | the class name `Harness\DoesNotExist` plays the marker's role, because the message cannot be chosen |
| `fatal` | `set_time_limit(1)` then `while (true) {}`: a CPU busy loop, because on Linux `max_execution_time` counts CPU time and `sleep()` would never trip it | `E_ERROR`, `Maximum execution time of 1 second exceeded` | same as `exception` | no marker; the leak token is `Maximum execution time` |
| `oom` | grow a string with `str_repeat()` after `ini_set('memory_limit', memory_get_usage(true) + 8 MiB)`, until it passes that limit | `E_ERROR`, `Allowed memory size of ... exhausted` | same as `exception` | no marker; the leak token is `Allowed memory size` |
| `swallow` | see below: handler echoes `MARKER` without rethrowing, then `throw new \RuntimeException(MARKER)` | `null` | `OutputGuard request ended before the response was sent; answered 500` | marker, present only in the `OutputGuard stray output excerpt:` debug line |
| `exit` | `echo MARKER, "\n"; exit();`, so stray output exists when the request ends early | `null`; a preceding `warning` from `TENT_HARNESS_EMIT` is non-fatal and filtered out by `OutputGuard::fatalError()` | `OutputGuard request ended before the response was sent; answered 500` | marker, present only in the `OutputGuard stray output excerpt:` debug line |

Assertion rules derived from the table:

- **Body**, on every failure path of every guard-active service (`tent_harness`, `tent_harness_log`, `tent_harness_dev_guard`): byte-identical to the responder fixture. In addition, the trigger's leak token, `Fatal error`, `Uncaught`, `/var/www` and `Stack trace` are all absent. The extra absence checks give a readable `FAIL` line when the fixture comparison fails.
- **stderr assertions only look at the guard's own lines** (`OutputGuard ...`). `log_errors = On` (`dockerfiles/tent/php/tent.ini`, also forced by the guard) makes PHP itself write `PHP Fatal error:  Uncaught RuntimeException: tent-harness-marker-5e1f in .../SmokeOutputMiddleware.php:NN` to Apache's stderr for `exception`, `error`, `fatal` and `oom`, on every service. That line is expected: logs are for operators, and only the body is a leak.
- **`tent_harness` stderr** (`LOG_LEVEL: error`): the marker and the leak tokens never appear in an `OutputGuard` line. For `exception`, `error`, `fatal` and `oom`, PHP's own `PHP Fatal error` line is asserted **present**, which proves diagnostics are not lost, as the guard docblock promises.
- **`tent_harness_log` stderr** (`LOG_LEVEL: debug`): the marker is expected, through the debug line shown in the table for `exception`, `swallow` and `exit`. It must never appear in an `OutputGuard` error-level line on any path.
- **Shape of the error-level line:** for `exception`, `error`, `fatal` and `oom`, assert a pattern such as `OutputGuard request failed: \S+ in \S+:\d+; answered 500` rather than a hard-coded type name and line number, so editing the middleware does not break the harness. For `swallow` and `exit`, assert the exact `request ended before the response was sent; answered 500` line.

### `swallow` trigger (decided)

- **Where the handler is installed:** inside `Harness\SmokeOutputMiddleware::processRequest()`, at request time, right before the throw. It is not installed in `harness/configuration/configure.php`. `set_exception_handler()` is process-global, so this has the same runtime effect as an operator's handler in `configure.php`. All triggers stay in one dispatch point, `configure.php` stays untouched and output-free, and the handler is only active on `swallow` requests. Other triggers on the same service (`exception`, `error`) keep exercising PHP's default "Uncaught ..." path.

  ```php
  } elseif ($item === 'swallow') {
      set_exception_handler(static function (\Throwable $e): void {
          echo MARKER, "\n";          // prints, does not rethrow
      });
      throw new \RuntimeException(MARKER);
  }
  ```

- **Rejected alternative:** installing the handler in `configure.php`, gated by an env var. It would be active for every request on that service, so `exception` and `error` would be swallowed too and would need yet another service. It also puts logic into a file that must stay minimal.
- **Expected outcome:** the handler returns, PHP ends the request, `discard()` never ran (`completed` is false), and the shutdown handler answers the clean 500. The marker must not appear in the body, and `status 200` must never appear for that path.
- **Log contract differs from the other triggers:** a swallowed exception is never recorded by PHP as an error, so `error_get_last()` is `null` and `OutputGuard::reportFailure()` takes its no-error branch. On `tent_harness` and `tent_harness_log` the stderr check for `swallow` therefore asserts exactly one error-level line, `OutputGuard request ended before the response was sent; answered 500`. It does not assert the "error type + `file:line`" line or the `OutputGuard failure message:` debug line the other triggers get.
- **Marker in the log on `tent_harness_log`:** in mode `log`, the bytes the handler echoed are dropped by `abandonBuffers()` and reported by `reportDiscarded()`: a `warn` line `OutputGuard discarded <n> bytes of stray output ...`, then a `debug` line `OutputGuard stray output excerpt: ...` that carries the escaped marker. So on `tent_harness_log` the marker is expected in stderr, through the stray-output excerpt and not through a failure message. On `tent_harness` (`discard`, `LOG_LEVEL: error`) no marker is expected in stderr.
- **Worker reuse:** PHP resets the exception handler at request shutdown under mod_php. The "next request on the same worker is clean" check is named explicitly for `swallow`: a normal path right after it must return the upstream response byte for byte, which proves the handler did not leak into the next request.

### Cycle behaviour

A trigger runs inside `processRequest()`, i.e. inside `RequestProcessor::handleRequest()`, with no `try`/`finally` above it. The exception, error or fatal therefore escapes to `index.php`'s caller level, `OutputGuard::discard()` is never reached for that request, and the shutdown handler of `#340` answers. The next request on the same Apache worker must be clean: this is asserted by running a normal path after each failure path.

### Detecting the state

`run.sh` distinguishes the four outcomes by what reaches the client and the log:

- a clean 500: status `500`, body exactly the responder's bytes, `Content-Type: text/plain`, `Cache-Control: no-store`, no upstream header;
- a leaked failure: the marker string, an absolute path, a stack trace or `Fatal error` present in the body;
- the raw behaviour of the negative controls: whatever PHP prints, asserted by containment;
- a harness that never loaded its configuration: the readiness poll times out.

### Scope (decided)

**In scope**

- `harness/configuration/SmokeOutputMiddleware.php`: `TENT_HARNESS_FAIL`, `/__harness/fail/<trigger>`, the six triggers and `MARKER`.
- `harness/run.sh`: the `FAILURE_PATHS` loop and its `check_*` functions, the follow-up `/json` check, the gating check, the image-cleanliness check, and the failure-path `--max-time 10`.
- The 500-body fixture, read at run time from the image under test (nothing committed).
- `docker-compose.yml`: one `TENT_HARNESS_FAIL` entry per harness Tent service, and nothing else.
- `docs/agents/dev-app.md`: the service matrix, "Reading a failure" and the mutation table.

**Out of scope**

- Any production file (`source/`, `dockerfiles/tent/`), and the guard implementation itself (`#340`).
- Fatals inside the deferred background refresh, a documented limitation of `#340`.
- Hardening against a hostile `configure.php`.
- Failures after the headers are sent. All six triggers fire in `processRequest()`, before `ResponseSender`, so the guard's `headers already sent, response left as is` branch stays unexercised end to end. Covering it needs a trigger in a response middleware or during sending, and assertions on a partial response, which is a different contract. This goes to the follow-up issue [#350](https://github.com/darthjee/tent/issues/350).
- Other HTTP methods and other SAPIs: the harness rule matches `GET` only and the images are Apache mod_php. The guard does not depend on the method, and no FPM image is shipped. No follow-up.
- Architectures: no change. httpbin is amd64-only, so the harness runs where it already runs.

**If the harness finds a real guard bug** (for example, `oom` on the dev image still leaks): open a separate fix issue that blocks this one, land the guard fix first, then this PR. `run.sh` gets no xfail or skip mechanism, because a harness that can be told to ignore a failure proves nothing. Fixing the guard inside this issue would break the "no production file changes" rule.

### Design decisions

| Decision | Choice | Rationale |
|---|---|---|
| Trigger selection surface | `GET /__harness/fail/<trigger>`, fired only when `<trigger>` is in the service's `TENT_HARNESS_FAIL` allowlist (decided) | Reuses the five existing services for every trigger, and lets a service refuse a trigger, which the gating check and the mutation table need. The path is visible in `PASS`/`FAIL` lines. A query string would collide with the proxied query assertions (`/response-headers?...`), and a header would not show up in the failure evidence. `TENT_HARNESS_EMIT` stays unchanged. |
| Where the triggers live | Extend `harness/configuration/SmokeOutputMiddleware.php`, `swallow`'s handler included (decided) | One dispatch point, one `TENT_HARNESS_EMIT` parse, no new wiring in `configure.php`. One class per trigger would add six files and six `require_once` lines for behaviour that differs only in the emitted failure. |
| Where the reduced limits come from | Set by the `fatal` / `oom` triggers themselves, per request (`set_time_limit(1)`, relative `ini_set('memory_limit', ...)`) (decided) | No new service, no env vars, `configure.php` untouched, and no production file changes. Per-request limits are reset at request shutdown, so the clean baseline stays byte-identical, which the follow-up `/json` check proves. |
| Marker string | `SmokeOutputMiddleware::MARKER`, asserted absent from the body and from every error-level line, and present in the `tent_harness_log` debug lines listed in [Trigger steps](#trigger-steps-decided) | A secret-shaped payload is exactly what leaked before `#340`; the marker is the cheapest way to prove the message is logged and not printed. |
| Negative controls | Containment assertions only, unchanged in structure | The `off` services are supposed to leak; asserting exact bytes there would test PHP, not Tent. |

### Edge cases (pinned)

- `oom`: PHP discards every userland buffer on OOM, so the assertion is on the body (clean 500, no `Fatal error`, no path) and on the log line; the guard's "closed early" bookkeeping must not report a normal completion.
- `exit()`: `#340` turns an `exit()` before the response into a 500. The `exit` trigger echoes the marker itself before calling `exit()`. The harness asserts the 500 and that the marker never reaches the body.
- `swallow`: the installed handler prints and does not rethrow; PHP still terminates the request, so the shutdown handler answers. Assert 500 plus `status 200` never appearing for that path.
- **A second request after each failure, on the same worker:** asserted clean, to prove the guard leaves no state behind. `run.sh` starts a fresh `harness_client` container per request, and Apache prefork may serve a new connection from any child, so the failure path and the follow-up `/json` are sent in **one curl invocation** (`curl ... <failure-url> <json-url>`) over a keep-alive connection. Under prefork, a keep-alive connection stays on the same child. The check asserts reuse with `--write-out '%{num_connects}'` equal to `0` for the second URL. If Apache closes the connection after the 500, it fails with a clear `connection not reused` message instead of passing on another worker. The claim is worded honestly: "same connection, hence same prefork child". **Fallback**, if reuse proves impossible in practice: drop the "same worker" claim, and keep the follow-up only as a "service still healthy" check (documented in `dev-app.md`).
- **stderr isolation per request:** `docker logs` is cumulative, so `run.sh` records the container's stderr line count before each failure request and asserts on the delta afterwards. Apache flushes asynchronously, so it polls for up to 2 s until the expected `OutputGuard` line appears before asserting. This is preferred over `docker logs --since`, whose timestamps have second granularity across containers.
- Readiness: the readiness poll keeps using `/status/204` on the clean path, so a trigger path can never satisfy or break a readiness predicate.
- `LOG_LEVEL=error` on `tent_harness` hides `warn` lines; the absence of the `ResponseSender` warning is therefore proven on `tent_harness_log`, as the existing harness already states.
- Dev services: `log_errors` is not configured in the dev image, so their stderr is not a contract; only status and body are asserted there.
- **500-body fixture (decided): read at run time from the image under test.** Before the services start, `run.sh` reads `ServerErrorResponder::BODY` from the tested image, for example `docker run --rm --entrypoint php darthjee/tent:<version>-verify-<arch> -r 'require "/var/www/html/lib/service/ServerErrorResponder.php"; echo Tent\Service\ServerErrorResponder::BODY;'`, and keeps the bytes in a temporary file. Today that is `Internal Server Error`, with no trailing newline. The dev services use the same constant, read from the working tree's `source/source/lib/service/ServerErrorResponder.php`. Every failure body is compared byte for byte against that file. Nothing is committed, so the fixture cannot drift from the code. The constant is read instead of capturing `respond()` output, so a mutated responder that prints extra bytes still differs from the fixture, and the corresponding mutation row stays meaningful. Rejected: a committed static file, which drifts silently and breaks the harness on every legitimate responder change.

### Performance & security (decided)

#### Performance

- **Extra requests:** about 60 per run (6 triggers × 5 services, plus one follow-up `/json` request after each failure path), all on the internal Compose network.
- **`fatal`:** about 1 s of CPU per request on the 4 services that allow it, so about 4 s per run. It is deterministic under CI load, because `max_execution_time` counts CPU time, not wall time.
- **`oom`:** about 8 MiB above current usage per request, which is negligible.
- **Backstop:** failure-path requests in `run.sh` use an explicit curl `--max-time 10`. If a limit silently fails to apply, the run reports a `FAIL` line quickly instead of hanging until the CI job times out. Normal paths keep their current curl options.

#### Security

- **The trigger code is a deliberate on-demand crash switch,** which is acceptable only because it never ships. Today the only protection is the `SmokeOutputMiddleware` docblock ("must never be placed in an image build context").
- **New image-cleanliness check in `run.sh`,** run before the services start and without the configuration mount, so it inspects what actually ships. It asserts that the tested image contains no harness code, for example `docker run --rm --entrypoint sh darthjee/tent:<version>-verify-<arch> -c '! grep -rq "namespace Harness" /var/www/html'`, reported as `PASS image no harness code`. Without the mount the `/__harness/` path does not exist, so nothing in production can reach a trigger.
- **The `TENT_HARNESS_FAIL` allowlist is not a security boundary.** It exists for the gating check and the mutation table. The boundary is that the code is not in the image, which the check above enforces.
- **The marker is not a secret.** It is a fixed public token used only to detect leaks. The secret-shaped wording in the design decisions is the rationale for having a marker at all.
- **Out of scope:** hardening Tent against a hostile `configure.php`. An operator who controls the configuration is already fully trusted.

### Testing

- `harness/run.sh` is the test: every new check must print `PASS <service> <path> <check>` on success and reach the `FAIL` evidence on regression.
- New checks, per trigger on `tent_harness` and `tent_harness_log`: `status 500`, `body is the server error fixture`, `Content-Type: text/plain`, `Cache-Control: no-store`, `upstream headers absent`, `no marker in body`, `no absolute path in body`, plus a stderr check for the guard's error-level line and, on `tent_harness_log`, the debug excerpt line.
- Same checks on `tent_harness_dev_guard`, to prove the guard is independent from `display_errors`; containment-only checks on `tent_harness_off` and `tent_harness_dev_off`.
- Mutation table additions, run through `COMPOSE_FILE=docker-compose.yml:/path/to/mutation.yml make ci-harness ARCH=<arch>`, one per trigger: disabling the trigger (`TENT_HARNESS_FAIL: ""`, which turns the failure path into a proxied `404`), forcing the guard to `off` on a guard service, and mounting an `OutputGuard`/`ServerErrorResponder` variant that prints the marker into the body. Each must turn the run non-zero. One more row for the image-cleanliness check: a build whose image contains `SmokeOutputMiddleware.php` (for example copied into `configuration/` of the tested image) must make `PASS image no harness code` fail.
- `make ci-harness VERSION=0.0.0` must keep failing with the "run `make ci-verify-tent` first" message, before pulling anything.
- The six existing checks must still pass unchanged, including the byte-identical body and the ordered header comparison against upstream.

### Implementation notes

- New files: none. The 500-body fixture is read at run time (see Edge cases). All triggers go into `SmokeOutputMiddleware.php`, and `configure.php` is unchanged.
- `harness/run.sh`: add a `FAILURE_PATHS` list with its own loop (no reference fetch; `REQUEST_PATHS` unchanged), plus the follow-up `/json` check after each failure path and the gating check, leave `CLEAN_SERVICES`/`TENT_SERVICES` unchanged (no new service), and add the failure assertions as new `check_*` functions beside `check_clean_response` and `check_corrupted_response`. `pass`/`fail` stay the only reporting primitives, so every new check appears in the `PASS` stream and in the failure evidence.
- `docker-compose.yml`: no new service and no `links:` change. Each existing harness Tent service only gains a `TENT_HARNESS_FAIL` entry (see Semantics 1 for the values). The `x-harness-prod` / `x-harness-dev` anchors stay the only place where image tags are written; a `BASE_VERSION` bump still updates the dev tag in one place.
- The harness publishes no port and runs in its own Compose project (`tent-harness-<pid>`), removed on exit: nothing changes there; keep `TENT_HARNESS_READY_TIMEOUT` as the only readiness bound.
- `docs/agents/dev-app.md`: the service matrix gains the failure rows, the "Reading a failure" section gains the trigger paths, and the mutation table gains one row per new trigger — a harness that cannot fail proves nothing.
- Follow the repository conventions: PHP PSR-12 via `composer lint` in `tent_tests`, English in code and docs, atomic commits with tests and implementation together, docs in separate commits, one PR for the issue.

### Context

- Issue: [darthjee/tent#346](https://github.com/darthjee/tent/issues/346), spawned from [#340](https://github.com/darthjee/tent/issues/340) ("OutputGuard: discard buffered output and emit a 500 on fatal errors that skip finally"), which implemented the guard and left real-SAPI verification to this issue. The pattern mirrors [#334](https://github.com/darthjee/tent/issues/334) for [#335](https://github.com/darthjee/tent/issues/335).
- Affected area: `harness/` only (`run.sh`, `configuration/`), plus the harness services of `docker-compose.yml` and the documentation in `docs/agents/dev-app.md`. The `harness` agent owns the directory.
- Reference documentation: [Dev Application](https://github.com/darthjee/tent/blob/main/docs/agents/dev-app.md), [Runtime Flow](https://github.com/darthjee/tent/blob/main/docs/agents/flow.md), [Architecture](https://github.com/darthjee/tent/blob/main/docs/agents/architecture.md), [AGENTS.md](https://github.com/darthjee/tent/blob/main/AGENTS.md).
- CI: `verify-tent-linux` runs the harness as an extra step on branches, against the image it has just built; it does not gate the tag release. The new checks run there automatically once they are in `run.sh`.
- Out of scope: the guard implementation itself (`#340`), and fatals inside the deferred background refresh, a documented limitation of `#340`.
- Follow-up: [#350](https://github.com/darthjee/tent/issues/350) covers failures after the headers are sent (the guard's `headers already sent, response left as is` branch).

## Benefits

- The 500 path of `#340` is executed against the real SAPI, ini files and Apache stderr, which the PHPUnit suite cannot do.
- Every guard regression (a leaked diagnostic, a lost log line, state left on the worker, harness code shipped in the image) turns `make harness` and `verify-tent-linux` red, as proven by the mutation table.
- No production file changes and no new harness service: the existing services and the `/__harness/fail/<trigger>` path cover all six triggers.
