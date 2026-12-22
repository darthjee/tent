# Stray output

Tent sends the status, the headers and the body of a response once, at the end of the request. Output which reaches the client earlier stops PHP from sending the status and the headers: the client gets a `200` without the upstream headers, with that output in front of the body. Typical sources are an `echo` or `var_dump()` left in a middleware, a byte order mark or blank line before `<?php` in a configuration or extension file, and a warning printed by `display_errors`.

Tent's entry point, `index.php`, guards against this: it drops any output printed before the response is sent, so the status, headers and body come from the `Response`. The guard starts before Tent's classes, your `extension/loader.php` and your `configuration/configure.php` are loaded.

In the `discard` (default) and `log` modes, the guard also turns a [failed request](#failed-requests) into a `500` which carries no error message, and sets two PHP settings at runtime, on every request:

- `display_errors` is set to `0`, so PHP does not print its diagnostics;
- `log_errors` is set to `1` when it was off, so those diagnostics go to the [error log](./php-error-output.md#where-diagnostics-go).

The protection therefore does not depend on your PHP configuration or on the Docker image, and [source-tarball deployments](./php-error-output.md#source-tarball-deployments) get it too.

## `TENT_OUTPUT_GUARD`

This environment variable selects the mode of the guard.

| Value | Stray output | [Failed request](#failed-requests) |
|-------|--------------|------------------------------------|
| `discard` (default, also used when unset, empty or blank) | Dropped silently | Answered with a `500` and [logged](#failure-log-lines) |
| `log` | Dropped and [reported in the log](#log-lines) | Answered with a `500` and [logged](#failure-log-lines) |
| `off` | Not guarded: it reaches the client and can cost the response its status and headers, which Tent [logs](#headers-already-sent) | Left to PHP, and so is `display_errors` |

Use `off` only while debugging.

Values are case-insensitive, and surrounding whitespace is ignored. Any other value behaves as `discard` and writes this line to the log on every request:

```text
[WARN] unknown TENT_OUTPUT_GUARD value 'verbose', using discard
```

With Docker Compose:

```yaml
services:
  proxy:
    image: darthjee/tent:latest
    environment:
      - TENT_OUTPUT_GUARD=log
```

## Log lines

In `log` mode, a request which printed stray output logs the number of bytes dropped and an excerpt of them. For example, when a middleware runs `echo "debug:\n";`, the `darthjee/tent` image writes to the [error log](./php-error-output.md#where-diagnostics-go):

```text
[<time>] [php:notice] [pid <pid>:tid <tid>] [client <address>:<port>] [WARN] OutputGuard discarded 7 bytes of stray output before the response was sent
[<time>] [php:notice] [pid <pid>:tid <tid>] [client <address>:<port>] [DEBUG] OutputGuard stray output excerpt: debug:\\n
```

- The excerpt holds the first 200 bytes, followed by `…(truncated)` when more was dropped. Tent writes newlines, carriage returns and tabs as `\n`, `\r` and `\t`, and other control characters as `\xHH`. Apache then escapes backslashes and non-ASCII bytes, so its log shows a newline as `\\n` and `…` as `\xe2\x80\xa6`.
- Neither line is written when there was no stray output. They do not say which file printed it; only the [headers-sent line](#headers-already-sent), for output which already cost the response its headers, names a location.
- The lines are also written when the request [fails](#failed-requests), before the [failure lines](#failure-log-lines). After memory exhaustion PHP drops its output buffers itself, so the lines can be missing.
- If your code closes the guard's buffer (for example, with an `ob_end_clean()` which has no matching `ob_start()`), whatever is printed afterwards reaches the client. When the request then completes, or fails, `log` mode writes:

```text
[WARN] OutputGuard buffer was closed before the response was sent; stray output may have reached the client
```

- On a failed request, this closed-buffer line comes before the [failure lines](#failure-log-lines).
- It is not written when PHP itself drops the guard's buffer after memory exhaustion. If your code had already closed that buffer before the memory ran out, the line is written.
- It is not written either if your code opens a new output buffer after closing the guard's, and the new one is still open when the request ends, even though output may have reached the client.

> **Warning:** the excerpt may contain sensitive data. A `var_dump()` of a request or of the configuration can print `Authorization` headers, cookies or credentials. The excerpt is logged at `debug` level, and `LOG_LEVEL` defaults to `debug`. Set `LOG_LEVEL=info` or higher to remove it: with `info` or `warn`, the byte-count line stays. With `error`, the byte-count line, the closed-buffer line, the unknown-value warning and the [headers-sent line](#headers-already-sent) are not written either; only the `error` [failure lines](#failure-log-lines) remain. `LOG_LEVEL` values are lowercase.

## Headers already sent

If the headers were already sent when Tent is about to send the response, Tent cannot emit its own: the status and the headers it set are not sent, but the body still is. In the `discard` and `log` modes, typical causes are a [`flush()`](#what-the-guard-does-not-cover) and output printed after the guard's buffer was closed. In `off` mode, [stray output](#stray-output) can cause it too.

Tent then writes this line at `warn` level, in every [`TENT_OUTPUT_GUARD`](#tent_output_guard) mode, `off` included:

```text
[WARN] ResponseSender headers already sent (output started at /var/www/html/extension/ExampleMiddleware.php:16); status 200 and 3 headers dropped
```

- The line gives the status Tent dropped and the number of header lines dropped with it. Header values are never logged.
- The location, `<file>:<line>`, is where PHP reports that the output started. Control characters in the path are escaped, as in the [stray output excerpt](#log-lines). When PHP reports no file, as after a `flush()` in the `darthjee/tent` image, the line reads `output started at unknown location`.
- It is not the `log` mode [closed-buffer line](#log-lines). That one says output may have reached the client; this one says the headers were lost, and where the output started. One request can write both.
- A request which [fails](#failed-requests) before the response is sent does not write it.
- `LOG_LEVEL=error` hides it.

## Failed requests

In the `discard` and `log` modes, a request fails when:

- it ends before Tent starts sending the response: an uncaught exception or `Error`, a fatal error such as memory exhaustion or the execution time limit, `exit` or `die`, or an exception caught by your own `set_exception_handler()` handler; or
- PHP records a fatal error after that point.

This covers your custom classes, and the loading of `extension/loader.php` and `configuration/configure.php`. If the headers are still unsent, Tent answers:

```text
HTTP/1.1 500 Internal Server Error
Cache-Control: no-store
Content-Type: text/plain;charset=UTF-8

Internal Server Error
```

- Every header queued until then is dropped, including those set with `header()` (`Set-Cookie` and `Location`, for example), and a status set by your code is replaced. Headers added by Apache, such as `Server`, are still sent.
- Tent sets `Content-Type: text/plain`; PHP appends the charset.
- Output still buffered is dropped. The error message and the stack trace are not part of the response (see the exceptions in [What the guard does not cover](#what-the-guard-does-not-cover)).

If the headers were already sent before the failure (for example, your code called `flush()`, or closed the guard's buffer and printed), Tent cannot answer a `500`: the response is left as is, and the failure is only logged. After a `flush()`, for example, the client keeps a `200`.

With `TENT_OUTPUT_GUARD=off`, Tent does none of this: PHP decides what the client receives, depending on `display_errors` (see [on a fatal error](./php-error-output.md#where-diagnostics-go)).

### Failure log lines

Both the `discard` and the `log` modes write these lines to the [error log](./php-error-output.md#where-diagnostics-go). For example, when a middleware throws `new RuntimeException('marker')`, the `darthjee/tent` image writes PHP's own line followed by two lines from Tent (stack traces shortened here):

```text
[<time>] [php:error] [pid <pid>:tid <tid>] [client <address>:<port>] PHP Fatal error:  Uncaught RuntimeException: marker in /var/www/html/extension/ExampleMiddleware.php:16\nStack trace:\n#0 ...
[<time>] [php:notice] [pid <pid>:tid <tid>] [client <address>:<port>] [ERROR] OutputGuard request failed: E_ERROR in /var/www/html/extension/ExampleMiddleware.php:16; answered 500
[<time>] [php:notice] [pid <pid>:tid <tid>] [client <address>:<port>] [DEBUG] OutputGuard failure message: Uncaught RuntimeException: marker in /var/www/html/extension/ExampleMiddleware.php:16\\nStack trace:\\n#0 ...\xe2\x80\xa6(truncated)
```

| Level | Message | Written when |
|-------|---------|--------------|
| `error` | `OutputGuard request failed: <TYPE> in <file>:<line>; answered 500` | A fatal error ended the request, uncaught exceptions included |
| `error` | `OutputGuard request ended before the response was sent; answered 500` | The request ended early without a fatal error: `exit`, `die`, or an exception caught by your exception handler |
| `debug` | `OutputGuard failure message: <message>` | With the `request failed` line only |

- When the headers were already sent, both `error` lines end with `headers already sent, response left as is` instead of `answered 500`.
- `<TYPE>` is `E_ERROR`, `E_PARSE`, `E_CORE_ERROR`, `E_COMPILE_ERROR`, `E_USER_ERROR` or `E_RECOVERABLE_ERROR`. An uncaught exception is reported as `E_ERROR`, and its message starts with `Uncaught`.
- The `error` lines never carry the error message. The `debug` line holds its first 200 bytes, escaped and truncated like the [stray output excerpt](#log-lines).
- `LOG_LEVEL` filters these lines: the `error` lines are written at every level, and the `debug` line only at `debug`, the default. This filtering needs Tent's `Logger`. For a failure before it is loaded, which is only possible very early in Tent's own `loader.php`, the lines go straight to PHP's `error_log()`, with the same `[LEVEL]` prefix and no filtering.

> **Warning:** treat the PHP error log as sensitive. The guard turns `log_errors` on, and PHP's own line (`PHP Fatal error: ...`) holds the error message, and the stack trace of an uncaught exception, whatever `LOG_LEVEL` is. Only Tent's own lines follow the `error` / `debug` split.

### Error reporters

Error reporters set up in `configure.php` (Sentry, Bugsnag, or your own `set_exception_handler()` and `register_shutdown_function()` calls) keep working: PHP calls them as usual, and in a shutdown function `error_get_last()` still returns the fatal error which ended the request.

- **Exception handlers.** What the handler prints is dropped, and so are the status and the headers it sets: the client receives Tent's `500`. PHP considers the exception handled and does not log it, and Tent's only failure line, `request ended before the response was sent`, does not name it, so make sure your handler records the exception.
- **Shutdown functions.** They run after the guard's own handler, so what they print is **not** dropped: it is appended to the response (see below).

## What the guard does not cover

- **`flush()`** sends the status and the headers at once, before Tent has set them, even though the output itself stays buffered. Do not call it. A request which then succeeds loses the status and the headers of its `Response` (see [Headers already sent](#headers-already-sent)), and for one which fails, Tent cannot answer a `500`.
- **`header()`** calls made by your code take effect on successful requests, even after something was printed. This is not a supported way to set headers: put them on the `Response`.
- **Output produced before `index.php` runs**, such as PHP's startup warning for a request body larger than `post_max_size` when `display_errors` is on.
- **Shutdown functions registered by your code**, including any registered from `configure.php`. They run after the guard's handler, and what they print is appended to the response, of successful and failed requests alike. For example, the body of a failed request becomes `Internal Server Error[user shutdown output]`. Do not print from them.
- **`display_errors` turned back on by your code**, for example with `ini_set('display_errors', '1')`. After memory exhaustion, PHP then sends its error message to the client, with a `200`. Do not do that.
- **Fatal errors in a background refresh under PHP-FPM.** [`CacheStalenessMiddleware`](../middlewares/cache-staleness.md#cachestalenessmiddleware) defers its refresh until after the response with `fastcgi_finish_request()`, and the guard does not see a fatal error raised there. The client is unaffected, and PHP's error log records it. Under `mod_php`, as in the `darthjee/tent` image, the refresh runs before the response is sent, so a fatal error in it fails the request like any other.

[← Back to Reference](../reference.md)
