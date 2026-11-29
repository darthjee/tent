# Plan: OutputGuard: discard buffered output and emit a 500 on fatal errors that skip finally

Issue: [340-outputguard-discard-buffered-output-and-emit-a-500-on-fatal-errors-that-skip-finally.md](../../issues/340-outputguard-discard-buffered-output-and-emit-a-500-on-fatal-errors-that-skip-finally.md)

## Overview

In the `log` and `discard` modes, every request failure becomes a clean `500 Internal Server Error` with `Cache-Control: no-store`, and the error text never reaches the client. This covers engine fatals, uncaught or swallowed `Throwable`s, `exit()` and OOM. The changes:

- `index.php` drops its `try`/`finally`, so the guard's buffer stays open on failure.
- `OutputGuard` registers a completion-based shutdown handler, forces `display_errors = 0` (and `log_errors = 1`), and logs the failure.
- A new dependency-free `ServerErrorResponder` emits the 500.

`tent` writes the code and unit tests. `product-dev-extending` updates the operator and extension docs. The architect updates the agent docs and the README. End-to-end coverage is sub-issue #346 (harness), not this plan.

## Agents involved

- [tent](tent.md)
- [product-dev-extending](product-dev-extending.md)

## Shared contracts

Behavior produced by `tent` and documented by `product-dev-extending` (and the architect):

**Modes.** Everything below applies to `TENT_OUTPUT_GUARD=log` and `discard` (the default). `off` is unchanged: no buffer, no shutdown handler, no `ini_set`, raw PHP behavior.

**ini override** (in `OutputGuard::start()`, `log` / `discard` only):

- `display_errors` is set to `0`.
- `log_errors` is set to `1` when it was off, so diagnostics move to the log instead of disappearing.

**When the 500 is sent**, from the shutdown handler:

- the request never reached `OutputGuard::discard()` (engine fatal, uncaught `Throwable`, an exception swallowed by an operator's `set_exception_handler`, `exit()` / `die()`), **or**
- `discard()` was reached, but `error_get_last()` holds a fatal type (`E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR`);
- **and in both cases** `headers_sent()` is false. Otherwise the response is left as is and the failure is only logged.

**The 500** (`ServerErrorResponder::respond()`), in order:

1. `header_remove()` (every queued header is dropped);
2. status `500`;
3. `Content-Type: text/plain`;
4. `Cache-Control: no-store`;
5. body `Internal Server Error`.

**Log lines** (`[LEVEL] message`, the same format whether written through `Logger` or through the `error_log()` fallback used when `Logger` is not loaded). They are written in **both** `log` and `discard` modes, and `LOG_LEVEL` filters them as usual:

| Level | Message |
|---|---|
| `error` | `OutputGuard request failed: <TYPE> in <file>:<line>; answered 500` |
| `error` | `OutputGuard request failed: <TYPE> in <file>:<line>; headers already sent, response left as is` |
| `error` | `OutputGuard request ended before the response was sent; answered 500` (no fatal in `error_get_last()`) |
| `error` | `OutputGuard request ended before the response was sent; headers already sent, response left as is` |
| `debug` | `OutputGuard failure message: <message>`, escaped with `escape()`, truncated at 200 bytes, `…(truncated)` suffix when cut (only when there is a fatal) |

`<TYPE>` is the constant name (`E_ERROR`, `E_PARSE`, `E_CORE_ERROR`, `E_COMPILE_ERROR`, `E_USER_ERROR`, `E_RECOVERABLE_ERROR`). An uncaught exception shows up as `E_ERROR`, with `Uncaught …` in the debug message. `<file>` is escaped. The error-level line never carries the message text.

In `log` mode, the existing stray-output lines (`discarded N bytes …` at warn level, the excerpt at debug level) are still written when a failure drops stray output.

**Known limitations to document:**

- A fatal inside the deferred background refresh of `CacheStalenessMiddleware` (`fastcgi_finish_request()` + `register_shutdown_function`, PHP-FPM) is not seen by the guard. The client is unaffected, and PHP's `log_errors` records it.
- Output printed by a shutdown function that user code registers after the guard's is not guarded.

**Operator error reporters** (Sentry, Bugsnag, …) set up in `configure.php` keep working: PHP calls their exception and shutdown handlers as usual, and anything they print is dropped.

## Architect documentation commit

These files are in `architect` scope (not part of the split). Update them in a documentation commit, separate from the code commits:

- `docs/agents/architecture.md`:
  - `### Entry-point lifecycle` (~line 58): remove the `try`/`finally` steps, and describe `discard()` as the success-path marker and the shutdown handler as the failure path;
  - `### OutputGuard` (~line 67): the completion-based handler, the `ini_set` (it now depends on, and sets, an ini directive), the log lines, and the delegation to `ServerErrorResponder` (the guard itself still never touches status or headers);
  - a new `ServerErrorResponder` entry, and the source tree at ~line 13.
- `docs/agents/flow.md` (lines ~28 and ~64): the request lifecycle on failure.
- `README.md` (`TENT_OUTPUT_GUARD` bullet, ~line 335): mention that `log` / `discard` also turn request failures into a 500 and force `display_errors` off.

`docs/agents/dev-app.md` (the harness table) is updated by #346, not here.

## Notes

- Code and tests go in the same commits; documentation goes in separate commits (`docs/agents/contributing.md`).
- PHP 8.4 behavior was checked experimentally on `php:8.4-apache` while refining the issue:
  - an OOM wipes every output buffer itself (`ob_get_level()` is 0 in the shutdown handler);
  - `display_errors = stderr` is ignored under mod_php;
  - `Class not found`, `Failed opening required` and `ParseError` are thrown as `Error` (and `finally` runs);
  - the shutdown handler runs before PHP's final buffer flush.
- `ini_get()` returns raw strings (`"1"`, `"On"`, `""`): interpret `log_errors` with `filter_var(…, FILTER_VALIDATE_BOOLEAN)`.
