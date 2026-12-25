# Request Lifecycle

## Entry-point lifecycle (`source/source/index.php`)

The order of the entry point is part of the response contract:

1. `require_once` of `lib/service/ServerErrorResponder.php` and `lib/service/OutputGuard.php`, then `OutputGuard::fromEnvironment()` and `start()`, before anything else can print. `start()` also registers the guard's shutdown handler.
2. `require_once` of `loader.php`.
3. `ConfigurationLock::isConfigured()` on every request (it backfills the `configuration/.configured` marker of a legacy install), then the configuration bootstrap and `RequestProcessor::handleRequest()`. The bootstrap takes the first matching branch: `configuration/configure.php` exists, require it; `configuration/configuration.json` exists, load it; not configured, register the setup rules; otherwise (marker without configuration) register nothing and log a `warn` line saying that deleting `.configured` reopens setup.
4. `OutputGuard::discard()`, which drops stray output and marks the request as completed, then `send_response()` (`ResponseSender::send()`).

There is **no `try`/`finally`, on purpose**. `discard()` runs on the success path only. On any failure the guard's buffer stays open until shutdown, so PHP's `Fatal error: Uncaught …` message, or anything an operator's exception handler prints, is dropped, and the shutdown handler answers the request. A `finally` closing the buffer would let that text reach the client, and removing the shutdown handler would turn an exception into an empty 200 wherever `display_errors` is on.

## `OutputGuard` (`source/source/lib/service/OutputGuard.php`)

Keeps stray output (a `echo`, a displayed warning, a byte order mark) from reaching the SAPI before the status and headers, and keeps request failures away from the client. `start()` records the current buffer level and opens its own buffer, whose callback counts the bytes, keeps a 200-byte excerpt and returns an empty string, so memory stays bounded. `discard()` unwinds the buffers down to the recorded level, never touching the ones below it, and marks the request as completed: it must only be called when the request has succeeded.

The guard decides *when* a failure response is due and delegates *what* it looks like to [`ServerErrorResponder`](#servererrorresponder-sourcesourcelibserviceservererrorresponderphp); it never touches the `Response`, the status or the headers itself. As it is required before `loader.php`, the file must have no load-time dependency.

`TENT_OUTPUT_GUARD` selects the mode:

| Value | Stray output | Request failure |
|-------|--------------|-----------------|
| `discard` | Default (also for unset or empty values): dropped silently | 500 and log lines |
| `log` | Dropped; the byte count is logged at `warn` and an escaped excerpt (possibly sensitive) at `debug`. A `warn` line also reports that user code closed the guard's buffer before the response was sent (see below) | 500 and log lines |
| `off` | No buffer is opened. Set by the `tent_app` dev container, so that warnings stay visible | Raw PHP behaviour: no shutdown handler, no `ini_set` |

Any other value behaves as `discard` and logs a `warn` line on every request. Handlers or middlewares writing or streaming straight to the output are unsupported.

The closed-buffer line relies on what the buffer callback observed, not on the buffer level alone. PHP flags the last call of a buffer with `PHP_OUTPUT_HANDLER_FINAL`, and the guard marks itself as closed before ending its own buffer, so a `FINAL` call before that means someone else ended it. A buffer found gone with this recorded is reported on success and on failure alike (before the failure lines); only the failure path also logs the bytes received before the buffer went away. PHP removes the buffers itself after an out of memory error without such a call, so that case is not reported. Nor is a buffer which was ended and replaced by another one still open when the guard closes.

### Failure handling (`log` and `discard`)

Besides opening the buffer, `start()`:

- sets `display_errors` to `0`, and `log_errors` to `1` when it was off, so diagnostics move to the log instead of disappearing. Buffering stray output does not depend on any ini directive, but the override is the only fix for out of memory, where PHP discards every output buffer itself and prints the message directly (`display_errors = stderr` is ignored under mod_php);
- reserves 32 KB, which the shutdown handler frees first;
- registers a shutdown function calling `handleShutdown(error_get_last())`.

`handleShutdown(?array $lastError)` acts once per request. A fatal type is one of `E_ERROR`, `E_PARSE`, `E_CORE_ERROR`, `E_COMPILE_ERROR`, `E_USER_ERROR` or `E_RECOVERABLE_ERROR`.

| Situation | Behaviour |
|-----------|-----------|
| `discard()` never reached: engine fatal, uncaught or swallowed `Throwable`, `exit()` / `die()`, out of memory | Drain and drop the buffers, 500, log |
| `discard()` reached, last error is a fatal one | 500, log; the buffers are left alone |
| `discard()` reached, no fatal (a leftover warning included) | Nothing |

In both failing cases the 500 is only emitted when `headers_sent()` is false. Otherwise the response is left as is and the failure is only logged.

| Level | Message |
|-------|---------|
| `error` | `OutputGuard request failed: <TYPE> in <file>:<line>; <outcome>` |
| `error` | `OutputGuard request ended before the response was sent; <outcome>` (no fatal) |
| `debug` | `OutputGuard failure message: <message>`, escaped and truncated at 200 bytes (only with a fatal) |

`<outcome>` is `answered 500` or `headers already sent, response left as is`. The error message may hold sensitive data, so the guard's `error` line never carries it. That split covers Tent's own lines only: with `log_errors` on, PHP's own line includes the message whatever `LOG_LEVEL` is. Every guard line goes through one private `log()`, which uses `Logger` when it is loaded and otherwise writes to `error_log()` with the same `[LEVEL]` prefix, unfiltered by `LOG_LEVEL` (only possible for a failure early in `loader.php`).

Every side effect (shutdown registration, `ini_get` / `ini_set`, `headers_sent`, the responder, the `Logger` availability check and the fallback sink) is an optional constructor parameter. Unit tests must inject them: a real registration or `ini_set` would affect the PHPUnit process. `StandaloneLoadTest` checks in a bare PHP subprocess that the guard and the responder load without the rest of Tent.

Not covered:

- Output printed by a shutdown function registered after the guard's, any registered from `configure.php` included. Operator error reporters still run, and what their *exception* handlers print is dropped.
- A fatal inside the deferred background refresh of `CacheStalenessMiddleware` (PHP-FPM): the guard's handler runs before the refresh. The client is unaffected and PHP's `log_errors` records it.
- User code turning `display_errors` back on: on out of memory, PHP then sends its message to the client.
- Failures before the guard exists: PHP startup errors, or a parse error in `index.php`, `OutputGuard.php` or `ServerErrorResponder.php`.

## `ServerErrorResponder` (`source/source/lib/service/ServerErrorResponder.php`)

Emits the synthetic 500 of a failed request. `respond()` runs, in order: `header_remove()` (so that a half-sent upstream `Content-Length`, `Set-Cookie` or `Cache-Control` does not survive), status 500, `Content-Type: text/plain`, `Cache-Control: no-store`, and the body `Internal Server Error`. The default status emitter also sends the `HTTP/1.1 500` status line, because one set through `header('HTTP/…')` survives `header_remove()` and wins over `http_response_code()`.

The caller must check that the headers are still unsent. Like the guard, the class is required before `loader.php` and has no load-time dependency; it only uses literal strings, so it works after running out of memory. Its header remover and emitters are injectable, as in `ResponseSender`.

## `ResponseSender` (`source/source/lib/service/ResponseSender.php`)

Sends the final `Response` of a successful request: the status code (anything outside 100-599 becomes 500), every header line with `replace` off, so that repeated headers such as `Set-Cookie` all survive, and the body.

Before emitting, `send()` checks whether the headers were already sent, which happens when output escaped the guard: `TENT_OUTPUT_GUARD=off`, user code closing the guard's buffer, or code writing straight to the output. In that case the status and headers can no longer reach the client, so no status or header emitter is called (it would only raise PHP warnings), the body is still echoed and exactly one line is logged:

| Level | Message |
|-------|---------|
| `warn` | `ResponseSender headers already sent (output started at <file>:<line>); status <code> and <n> headers dropped` |

Control characters in `<file>` are escaped as in the guard's excerpt, `unknown location` replaces `<file>:<line>` when PHP reports no file, and header values are never logged. The class does not read the guard's mode: the line is independent of the guard's closed-buffer warning in `log` mode, and one request may write both. The `headers_sent` check and the two emitters are optional constructor parameters. The escaping duplicates `OutputGuard`'s on purpose, so that the guard keeps no load-time dependency.

[← Back to Architecture](../architecture.md)
