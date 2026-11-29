# Issue: OutputGuard: discard buffered output and emit a 500 on fatal errors that skip finally

## Background

#335 adds `Tent\Service\OutputGuard`: `index.php` opens an output buffer before `loader.php` is required and discards any stray output (warnings, BOMs, stray `echo`) right before `ResponseSender::send()` emits the status and headers. A `try`/`finally` covers exceptions.

Request failures were out of scope for #335 by agreement; this issue is the follow-up.

## Problem

When a request dies, the guard does not keep the failure away from the client. What reaches the client depends on the kind of failure and on `display_errors`. Failures fall into two classes:

- **Engine fatals**, which bail out and skip `finally`: `max_execution_time` exceeded, `E_COMPILE_ERROR` (e.g. `Cannot redeclare`), out of memory. The guard's buffer stays open until shutdown, except on OOM, where PHP discards every output buffer itself before printing the message.
- **Uncaught `Throwable`s**, for which `finally` *does* run: `Class not found` (forgotten `require_once`), `Failed opening required` (an `Error` since PHP 8), a `ParseError` in a mounted `configuration/configure.php`, any exception escaping `RequestProcessor`. `finally` closes the guard's buffer, and PHP then prints `Fatal error: Uncaught …` **outside the guard**.

Observed on `php:8.4-apache` (the production base image), with the guard in `discard` mode and a stray `echo` before the failure:

| Failure | `display_errors = Off` | `display_errors = On` |
|---|---|---|
| `max_execution_time`, `Cannot redeclare` | 500, empty body (PHP sets it) | **200, empty body** (the buffer drops the message) |
| Out of memory | 500, empty body | **200 with the fatal message** (absolute path, line) |
| Uncaught `Error` / `ParseError` / exception | 500, empty body | **200 with `Fatal error: Uncaught …`**: absolute paths, stack trace, and the exception message (which may contain a secret) |

The stray `echo` never reached the client in any case. What goes wrong is the status and the error text, not the stray output.

Gaps:

1. **The error text leaks** (`display_errors = On`): uncaught `Throwable`s and OOM put PHP's error message, with paths, stack trace and exception message, into a 200 response.
2. **Silent empty 200** (`display_errors = On`): the other engine fatals return a successful, cacheable empty response, so clients, monitoring and caches see success.
3. **No `Cache-Control: no-store` on any of these failures**, even with `display_errors = Off`, so a cache in front of tent may store the 500 or the 200.
4. **Tent itself never logs the failure**: it only appears if the operator enabled PHP's `log_errors`.

The production image (`display_errors = Off` since #329) only has gaps 3 and 4. Source-tarball deployments, where the operator owns the PHP ini and may leave `display_errors = On`, have all four.

## Scope

In scope, all in the `log` / `discard` modes:

1. `ServerErrorResponder`: new class and its unit tests.
2. `OutputGuard`:
   - tracking whether the request completed;
   - `handleShutdown()` and its shutdown registration;
   - the 32 KB reserve;
   - `ini_set` of `display_errors` / `log_errors`;
   - the log content split between levels, with the `error_log()` fallback;
   - not reporting an OOM-wiped buffer as "closed early";
   - unit tests for all of the above.
3. `index.php`: drop `try`/`finally`, and require `ServerErrorResponder` next to the guard. `loader.php` requires it too.
4. Docs: `docs/guides/tent/reference.md`, `docs/agents/architecture.md`, `README.md` (see Backward compatibility).

These ship together. Dropping `finally` without the shutdown handler would turn an exception into an empty 200 whenever `display_errors = On`.

Split off:

- **#346**, a sub-issue: end-to-end harness coverage of each failure type (new `TENT_HARNESS_EMIT` triggers and assertions), mirroring #334 for #335.

Out of scope:

- **Cache integrity on a fatal.** `FileUtils::writeAtomically()` writes to a temporary file and `rename()`s it, so a fatal can at most leave an orphan temporary file, or a body without its meta. That is existing behavior, unaffected here.
- **Fatals inside the deferred background refresh** of `CacheStalenessMiddleware`: a documented limitation (see Backward compatibility).
- **Rate limiting** of failure log lines: one bounded entry per request.
- **A configurable 500 body** or custom error page.
- **Different status codes per failure** (e.g. 503 or 504 for timeouts): always 500.
- **Errors before the guard exists:** a parse error in `index.php`, `OutputGuard.php` or `ServerErrorResponder.php` themselves, and PHP startup errors.
- **`TENT_OUTPUT_GUARD=off`**, which is unchanged.

## Solution

Four parts, all active in the `log` and `discard` modes only. `TENT_OUTPUT_GUARD=off` stays fully hands-off.

### 1. `index.php` keeps the buffer open on failure

Drop the `try`/`finally`. `$guard->discard()` runs **only on the success path**, right before `send_response()`. On any failure the buffer stays open until shutdown, so anything printed afterwards is dropped: PHP's `Fatal error: Uncaught …` message, or the output of an operator's exception handler.

Verified on `php:8.4-apache` with `display_errors = On`: `Class not found`, a `ParseError` in a required file, and an uncaught exception all became a clean 500 with `no-store`. An operator exception handler that echoes and rethrows also produced a clean 500, with its output dropped.

### 2. Completion-based shutdown handler

`start()` registers a thin `register_shutdown_function` closure. The logic lives in a public `handleShutdown(?array $lastError)`.

- **Trigger: the request never reached `discard()`.** This covers engine fatals, uncaught `Throwable`s, an exception swallowed by an operator's exception handler (which leaves `error_get_last()` empty), and `exit()`/`die()` in user code. When this happens, drain and drop the buffers through `closeBuffers()`, call `ServerErrorResponder` if `headers_sent()` is false, and log.
- **After `discard()`** (inside `send_response()`, a destructor, another shutdown function): act only on a fatal type in `error_get_last()` (`E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR`). Emit the 500 if headers are still unsent, otherwise only log. A leftover `E_WARNING` from a successful request is ignored.
- `error_get_last()` only supplies the **content** of the log line. When it holds no fatal (a swallowed exception, `exit()`), the line says the request ended before the response was sent.

### 3. The guard forces `display_errors = 0`

`start()` calls `ini_set('display_errors', '0')`. This is the only verified fix for the OOM leak: on OOM PHP discards every buffer itself and prints the message directly, so no userland buffer can catch it. Verified: OOM with `display_errors = On` became a clean 500 with `no-store`. As a side effect, PHP itself sets a 500 on fatals, a fallback if the handler cannot run.

- `display_errors = stderr` is not an option: PHP honors it only under CLI and CGI. Under mod_php and FPM it still prints into the response.
- So that no diagnostic is lost, when the guard turns `display_errors` off it also turns `log_errors` on if it was off. Diagnostics move to the log instead of disappearing.
- This amends the #335 rule in `docs/agents/architecture.md` that the guard "does not depend on any ini directive": the guard now sets one.

### 4. Emitting the 500: `ServerErrorResponder`

A new, dependency-free class `Tent\Service\ServerErrorResponder` emits the synthetic 500. **The guard decides *when*, the responder decides *what*.**

- **Loading:** `index.php` requires it next to `OutputGuard.php`, before `loader.php` (the loader also requires it, as it does `OutputGuard.php`). Like the guard, the file has no load-time dependency, so it works when the failure happens inside the loader.
- **Testability:** its status, header and header-removal functions can be swapped in tests, the same pattern `ResponseSender` already uses, since `header()` does nothing under the CLI and `http_response_code()` fails there. The default implementations are `http_response_code()`, `header()` and `header_remove()`.
- **What it emits, in order:**
  1. `header_remove()`: clears every queued but unsent header. This covers a half-sent upstream `Content-Length` / `Set-Cookie` / `Cache-Control: public` from an interrupted `ResponseSender::send()`, and a session cookie set in `configure.php`. Otherwise the 500 could carry a wrong `Content-Length`, set cookies, or be cacheable.
  2. Status `500`.
  3. `Content-Type: text/plain` and `Cache-Control: no-store`.
  4. Body `Internal Server Error`, mirroring `MissingResponse`'s `Not Found` / `text/plain`.
- **OOM-friendly:** only literal strings, no `Response`, no `Request`. There may not be a `Request` yet anyway, for example when `configure.php` fails before `new Request()`.
- **Preconditions** are the caller's job: the guard only calls it when `headers_sent()` is false.

The #335 rule that the guard "never touches the `Response`, the status or the headers" stays true for `OutputGuard` itself. The architecture doc gains a `ServerErrorResponder` entry and a note that the guard delegates the failure response to it.

### Alternatives considered

| Alternative | Why not |
|---|---|
| `catch (Throwable)` in `index.php`, forwarding to the operator's exception handler | Closes the `Throwable` leak, but needs code to find and call the operator's handler and to cope with it rethrowing or calling `exit()`. Dropping `finally` gets the same result with less code, and PHP calls operator handlers itself. |
| The guard calls `set_exception_handler` | An operator's `set_exception_handler` in `configure.php` replaces it, and the 500 is lost. |
| Trigger only on a fatal type in `error_get_last()` | An exception swallowed by an operator handler, or an `exit()`, still yields an empty 200 (verified). |
| Leave `display_errors` alone and document the OOM case | Leaves the only remaining leak open on source-tarball deployments. |
| Bare `http_response_code()` / `header()` calls inside `OutputGuard` | Breaks #335's rule outright and is hard to unit test. |
| A `ServerErrorResponse` model sent through `ResponseSender` | Not available while the loader is incomplete, allocates objects under OOM, needs a `RequestInterface`, so it would still need a bare-call fallback: two paths. |
| Docs only ("use `display_errors = Off`") | Fixes none of the gaps on its own: no `no-store`, no tent log line. |

## Edge cases

| Situation | Expected behavior |
|---|---|
| Engine fatal during `handleRequest()` or in `configure.php` (`max_execution_time`, `Cannot redeclare`) | `discard()` not reached: drain and drop the buffer, emit the 500, log. |
| Uncaught `Throwable` (`Error`, `ParseError`, exceptions) | `discard()` not reached and no `finally`, so PHP's message lands in the open buffer and is dropped. Emit the 500, log. |
| An operator exception handler swallows the exception | `discard()` not reached: the 500 is emitted although `error_get_last()` is empty. The handler's output is dropped. The log line says the request ended before the response was sent. |
| `exit()` / `die()` in user code before the response | Same as a swallowed exception: 500 and a log line. |
| Failure inside `loader.php`, before `Logger` is loaded | Emit the 500. Log through `Logger` when `class_exists(Logger::class, false)`, otherwise fall back to `error_log()`. `OutputGuard.php` keeps no load-time dependency. |
| Fatal inside `send_response()`, after `discard()` | If `headers_sent()`, only log and leave status and body alone. Otherwise emit the 500. |
| Fatal after a successful send (destructor, other shutdown function) | `headers_sent()` is true, so only log. |
| Out of memory | `display_errors` is forced off, so nothing is printed and headers stay unsent. PHP has discarded every buffer (`ob_get_level()` is 0 in the handler). Emit the 500 and log. The gone buffer must **not** be reported as "closed early by user code". The handler stays allocation-light, and `start()` reserves about 32 KB, which the handler frees first. |
| User code opened buffers above the guard | `closeBuffers()` flushes them down into the guard's buffer, which drops everything. |
| User code closed the guard's buffer early | Output, and possibly headers, already went out. If headers are unsent, emit the 500. Otherwise only log, like `reportEarlyClose()`. |
| Shutdown function registered later by user code prints output | It runs after our handler has closed the buffer, so its output is not guarded. Accepted and documented. |

Decisions:

- **Modes:** everything above is active in `log` and `discard` only. `TENT_OUTPUT_GUARD=off` stays fully hands-off: no buffer, no shutdown handler, no `ini_set`.
- **Logging the failure:** always, in both `log` and `discard` modes, because a failure is not stray output. The content is split between levels; see Performance & security.
- **500 response:** emitted by `ServerErrorResponder`: headers cleared, then `Internal Server Error`, `text/plain`, `Cache-Control: no-store`.
- **Testability:** `handleShutdown(?array $lastError)` is called directly by unit tests, so PHPUnit's own process shutdown is never involved.

## Performance & security

Performance:

- On every request the cost is one `register_shutdown_function` closure, one `ini_set`, and the 32 KB reserve: microseconds, and short-lived memory per worker.
- On the success path the handler sees that `discard()` ran and `error_get_last()` holds no fatal, and returns early: no buffer work, no log call. `capture()` is unchanged.
- On the failure path cost is irrelevant: the request is already lost.

Security:

- **Rule: the client never sees the error.** The 500 has the fixed body `Internal Server Error` and never carries the error message, whatever `display_errors` was set to.
- **No caching of the failure:** the 500 carries `Cache-Control: no-store`, so a CDN or reverse proxy in front of tent cannot store it. Cache files left half written by a fatal are a separate `CacheStalenessMiddleware` concern and out of scope here.
- **Where logs go:** `LoggerInstance` already writes through `error_log()`, so the fallback used when `Logger` is not loaded uses the same destination. The fallback adds the `[ERROR]` / `[DEBUG]` prefix itself so its lines look the same. `error_log()` never writes into the response body.
- **What gets logged:** the error message can embed sensitive data. An `E_PARSE` in `configure.php` quotes the token it could not parse, which may be part of a secret, and `TypeError`/`ValueError` messages can include request or upstream values. Following #335's rule that sensitive content is only logged at debug:
  - **error level:** the error type, `file:line`, and no message text (or "request ended before the response was sent" when there is no fatal);
  - **debug level:** the message, passed through `escape()` (blocks log injection) and truncated to `EXCERPT_BYTES` (200), with the existing `…(truncated)` suffix.
- **Stray output dropped by a failure:** in `log` mode the existing `reportDiscarded()` runs as on a normal request (`closeBuffers()` already calls it): byte count at warn level, excerpt at debug level.
- **Log flooding:** a client who can trigger failures at will (for example OOM through a huge body) produces at most one bounded entry per request. Rate limiting is out of scope.

## Backward compatibility

Ships as a **bug fix**: no new environment variable. The new behavior applies to the `log` and `discard` modes only:

| Today | After |
|---|---|
| Engine fatal with `display_errors = On`: empty 200 | 500, `Internal Server Error`, `Cache-Control: no-store` |
| Uncaught `Throwable` / OOM with `display_errors = On`: 200 with the error text | Same clean 500 |
| Any failure with `display_errors = Off`: 500 without `Cache-Control` | Same 500, now with `no-store` and a fixed body |
| `exit()` in user code before the response: empty 200 | 500 |
| Tent never logs the failure | Error-level line (type, `file:line`), message at debug |
| `display_errors = On` in the operator's ini | Forced off by the guard; diagnostics go to the log (`log_errors` turned on if needed) |
| `TENT_OUTPUT_GUARD=off` | **Unchanged**: no buffer, no handler, no `ini_set`, raw PHP behavior |

No client can reasonably depend on an empty 200 or on a leaked stack trace. `TENT_OUTPUT_GUARD=off` is the documented way back to raw PHP behavior.

Kept compatible:

- **Debug recipe:** `docs/guides/tent/reference.md` tells operators who want diagnostics in the response to mount a `zz-local.ini` with `display_errors = On` *and* set `TENT_OUTPUT_GUARD=off`. That keeps working, because `off` skips the `ini_set` and the handler.
- **Dev stack:** `tent_app` in `docker-compose.yml` sets `TENT_OUTPUT_GUARD=off`, so developers still see raw errors.
- **Harness:** the existing services only emit `warning,echo`, never fatals. The production image already has `display_errors = Off`, so forcing it changes nothing there: `tent_harness_log` still sees `discarded 16 bytes` (the echo only). `tent_harness_dev_guard` (dev image, `display_errors` on, guard in `discard`) only asserts a clean response, which still holds. The warning now goes to the log instead of the dropped buffer.

Interactions:

- **Operator error reporters** (Sentry, Bugsnag, …) installed from `configure.php` through `set_exception_handler` / `register_shutdown_function`. Since tent no longer catches anything, PHP calls their exception handler as usual and all shutdown functions run. Their output is dropped by the still-open buffer, and the 500 goes out whether they rethrow or swallow the exception.
- **Deferred background refresh** (`CacheStalenessMiddleware`, PHP-FPM: `fastcgi_finish_request()` + `register_shutdown_function`). The guard's handler is registered at `start()`, so it runs *before* the refresh task. A fatal inside the refresh, such as an upstream timeout, is not seen by the guard. The client is unaffected (the response is already sent) and PHP's `log_errors` still records it. **Accepted and documented** as a known limitation.

Docs to update:

- `docs/guides/tent/reference.md`, Stray output: the sentence saying the guard "works with any `display_errors` value" must describe the failure behavior and the forced `display_errors = 0`.
- `docs/guides/tent/reference.md`, `TENT_OUTPUT_GUARD`: `log` / `discard` turn request failures into a 500 with `no-store`, log them, and force `display_errors` off; `off` leaves all of that to PHP. Mention the background-refresh limitation.
- `docs/agents/architecture.md`: the `OutputGuard` entry (no `finally`, completion-based handler, `ini_set`, delegation to `ServerErrorResponder`) and the `index.php` flow, which currently lists the `try` block.
- `README.md`'s `TENT_OUTPUT_GUARD` bullet, if its one-line summary would otherwise be misleading.

## Testing strategy

Unit tests (PHPUnit) in this issue. End-to-end verification against the real images is **#346**.

### Seams

Five side effects cannot run for real inside PHPUnit: shutdown registration (it would fire when the PHPUnit process exits), `ini_set` (it would change PHPUnit's own error display), `headers_sent()` (almost always `true` under the CLI), status/header emission, and the `Logger` → `error_log()` fallback (`Logger` is always loaded in the test bootstrap). All of them become **optional, defaulted constructor parameters** of `OutputGuard`, following `ResponseSender`'s injectable emitters. Tests pass them as PHP 8 named arguments; production code still calls `new OutputGuard($mode)` / `fromEnvironment()`.

- shutdown registrar (default `register_shutdown_function`);
- `ini_get` / `ini_set` (defaults: the PHP functions);
- `headers_sent` (default `headers_sent`);
- `?ServerErrorResponder` (default: a responder with the real PHP functions);
- Logger-availability check (default `class_exists(Logger::class, false)`) and fallback sink (default `error_log`).

### `ServerErrorResponderTest`

- Exact call order through the injected functions: `header_remove`, status `500`, `Content-Type: text/plain`, `Cache-Control: no-store`. The body is `Internal Server Error` (`expectOutputString`).
- A responder built with no arguments uses the real PHP functions (smoke test).

### `OutputGuardTest` (new cases; the existing ones are unchanged)

1. **`start()`:**
   - registers the shutdown function exactly once, even when called twice;
   - sets `display_errors = 0`;
   - sets `log_errors = 1` only when it was off;
   - in `MODE_OFF`: no registration and no `ini_set`.
2. **Completed request (`discard()` reached):**
   - no error → nothing happens;
   - leftover `E_WARNING` → nothing happens;
   - fatal with headers unsent → 500;
   - fatal with headers sent → log only.
3. **Request not completed:**
   - no error (swallowed exception or `exit`) → buffers drained to the base level, 500, error line "request ended before the response was sent";
   - fatal → 500, error line with the type and `file:line` and **no message text**, debug line with the message escaped (control characters) and truncated at 200 bytes with `…(truncated)`;
   - headers already sent → log only, no responder call.
4. **Buffers:**
   - user buffers opened above the guard are drained;
   - a buffer already wiped by OOM (level at base) produces **no** "closed early" warning.
5. **Modes:**
   - in `MODE_LOG`, the stray-output lines (`reportDiscarded()`) plus the failure lines;
   - in `MODE_DISCARD`, the failure lines only;
   - in `MODE_OFF`, `handleShutdown()` does nothing.
6. **Repeat calls:** `handleShutdown()` called twice emits a single 500.
7. **`Logger` fallback:** with the availability check forced to "unavailable", lines go to the injected sink with `[ERROR]` / `[DEBUG]` prefixes.

### No load-time dependency

A test runs a bare PHP subprocess (`PHP_BINARY`, no autoloader, no test bootstrap) that requires `OutputGuard.php` and `ServerErrorResponder.php` and instantiates both. It fails if either file gains a load-time dependency, since both must work before `loader.php`.

### Left to #346

Real `index.php` behavior without `finally`, the effect of the 32 KB reserve under a real OOM, the real `display_errors` override, and real status and headers on the wire for each failure type.
