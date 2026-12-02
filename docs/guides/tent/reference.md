# Reference

## Container paths

| Path inside container          | Purpose                                      |
|--------------------------------|----------------------------------------------|
| `/var/www/html/configuration/` | PHP rule files (mount your config here)      |
| `/var/www/html/static/`        | Static files served by `StaticFileHandler`   |
| `./cache` (default, relative)  | File cache written by `FileCacheMiddleware`  |
| `/etc/apache2/tent.d/`         | Apache overrides (`*.conf`; mount a file or a directory), for example for the [access log](#access-log), the [error log](#error-log), the [PHP log level](#overriding-the-defaults) and the [server identity](#server-identity). Loads last in `conf-enabled`, so it wins over `TENT_ACCESS_LOG_FORMAT`, `TENT_ERROR_LOG_FORMAT`, the image's other Apache settings and the distribution's `conf-enabled` settings |
| `/usr/local/etc/php/conf.d/tent.ini` | Production PHP settings shipped by the `darthjee/tent` image. Do not mount over it; add a [`zz-*.ini` file](#overriding-the-defaults) |
| `/etc/apache2/conf-enabled/00-tent-0-php-log-level.conf` | Log level shipped by the `darthjee/tent` image (`LogLevel warn php:info`). Override it through `/etc/apache2/tent.d/` |
| `/etc/apache2/conf-enabled/00-tent-error-log.conf` | [Error-log format](#error-log) shipped by the `darthjee/tent` image (no `Referer`). Override it through `/etc/apache2/tent.d/` |
| `/etc/apache2/conf-enabled/zz-tent-0-server-identity.conf` | [Server identity](#server-identity) shipped by the `darthjee/tent` image (`ServerTokens Prod`, `ServerSignature Off`). Override it through `/etc/apache2/tent.d/` |

## Handlers

| `type`          | Class                          | What it does |
|-----------------|--------------------------------|--------------|
| `default_proxy` | `DefaultProxyRequestHandler`   | Proxy with automatic Host header fix and file cache |
| `proxy`         | `ProxyRequestHandler`          | Bare proxy — no default middlewares |
| `static`        | `StaticFileHandler`            | Serve files from a local directory |

## Middlewares

| Class                                   | What it does |
|-----------------------------------------|--------------|
| `Tent\Middlewares\FileCacheMiddleware`   | Cache upstream responses to disk; serve on subsequent requests |
| `Tent\Middlewares\CacheCleanupMiddleware` | Delete stale cache directories on `POST`/`PATCH`/`PUT`/`DELETE` |
| `Tent\Middlewares\FilterQueryParamsMiddleware` | Allow-list or deny-list query parameters before forwarding |
| `Tent\Middlewares\SetHeadersMiddleware` | Set or override request headers before forwarding |
| `Tent\Middlewares\RenameHeaderMiddleware` | Move a header value to a different header name |
| `Tent\Middlewares\SetPathMiddleware`    | Rewrite the request path before the handler runs |
| `Tent\Middlewares\RedirectMiddleware`   | Rewrite path using regex and return a 302 response |

## Cache matchers

| Class                              | What it does |
|------------------------------------|--------------|
| `Tent\Matchers\StatusCodeMatcher`  | Cache only responses matching specified status codes or patterns (`'2xx'`, `200`, `301`) |
| `Tent\Matchers\RequestMethodMatcher` | Cache only requests with specified HTTP methods (`GET`, `HEAD`) |

## Rule matchers

| `type`        | Behavior                                        |
|---------------|-------------------------------------------------|
| `exact`       | Match URI exactly                               |
| `begins_with` | Match URI prefix                                |
| `ends_with`   | Match URI suffix                                |
| `regex`       | Match URI with regular expression pattern       |

## Access log

Apache writes one access-log line per request to the container's stdout (`docker logs`). The settings below are available in the `darthjee/tent` image from **1.4.0**. They configure the image, so they are not `configuration/` rules.

The access log is a separate stream from Tent's own log messages: `LOG_LEVEL` does not affect it. From 1.4.0, the `debug` message about an upstream response no longer includes the query string.

### `TENT_ACCESS_LOG_FORMAT`

This environment variable selects a named preset. It does not accept a format string; use a [drop-in file](#drop-in-overrides) for a custom format.

| Value | Access-log line |
|-------|-----------------|
| `safe` (default, also used when unset or empty) | No query string, no `Referer`, includes the request duration |
| `combined` | The legacy Debian line, with the query string and the `Referer` |

Any other value (values are case-sensitive) stops the container at startup, with exit code `1` and this message on stderr:

```text
TENT_ACCESS_LOG_FORMAT: invalid preset '<value>' (accepted: safe, combined)
```

### Safe format

```apache
LogFormat "%h %l %u %t \"%m %U %H\" %>s %O %D \"%{User-Agent}i\"" combined
```

The `safe` preset redefines Apache's `combined` format name with the line above, and `vhost_combined` with `%v:%p ` followed by the same string. Compared with the Debian format:

- `%m %U %H` (method, path, protocol) replaces `%r` (the full request line), which drops the query string.
- The `Referer` header is removed.
- `%D`, the time taken to serve the request in microseconds, is added before the user agent.

Each preset logs the same request, `GET /probe?token=SMOKE` with `Referer: http://x/?ref=LEAK`, as follows:

```text
# safe
127.0.0.1 - - [<time>] "GET /probe HTTP/1.1" 404 472 1040 "curl/8.14.1"

# combined
127.0.0.1 - - [<time>] "GET /probe?token=SMOKE HTTP/1.1" 404 472 "http://x/?ref=LEAK" "curl/8.14.1"
```

### Drop-in overrides

Tent loads every `*.conf` file in `/etc/apache2/tent.d/` last in Apache's `conf-enabled`, after both the image's and the distribution's files. So **a drop-in always wins** over `TENT_ACCESS_LOG_FORMAT`, [`TENT_ERROR_LOG_FORMAT`](#error-log), the image's [log level](#overriding-the-defaults) and [server identity](#server-identity), and the distribution's `conf-enabled` settings.

To change the format, redefine the `combined` and `vhost_combined` format names. The image's virtual host already logs through `combined`, so declaring a new format name with another global `CustomLog` does not replace its line.

For example, this `my-log.conf` removes the client address from the `safe` line:

```apache
LogFormat "%t \"%m %U %H\" %>s %O %D \"%{User-Agent}i\"" combined
LogFormat "%v:%p %t \"%m %U %H\" %>s %O %D \"%{User-Agent}i\"" vhost_combined
```

Mount it with `-v ./my-log.conf:/etc/apache2/tent.d/my-log.conf:ro` (or the same entry under `volumes:` in Docker Compose). You can also mount a whole directory of `*.conf` files onto `/etc/apache2/tent.d/`.

- Files without the `.conf` suffix are ignored.
- A drop-in is regular Apache configuration, so a syntax error in it stops the container at startup.
- An invalid `TENT_ACCESS_LOG_FORMAT` value stops the container even when a drop-in is mounted.

### What can still be logged

The `safe` preset does not remove every sensitive value:

- **Tokens in the path** (for example `/reset/<token>`) are still logged. If your routes carry secrets, use a drop-in format that leaves the path (`%U`) out.
- **Client address** (`%h`) is personal data. When Tent sits behind a reverse proxy, it is the proxy's address, not the end user's.
- **HTTP Basic user name** (`%u`): when a request sends `Authorization: Basic`, its user name is logged, although Apache authentication is not configured. The password is not logged. If your clients send an API key as the user name, use a drop-in format without `%u`.
- **Apache error log** (stderr): from 1.5.0, its [default format](#error-log) omits the `Referer`. Still logged: the client address; request data inside Apache's own messages (for example `AH00126: Invalid URI in request GET /x?token=...` for a malformed request, query string included); and the [PHP diagnostics](#php-error-output) (error messages, stack-trace argument values). Restoring Apache's stock format (`TENT_ERROR_LOG_FORMAT=stock`, or a drop-in) brings the `Referer`, query string included, back.
- **Upstream logs:** Tent still forwards the `Referer` header upstream, so the upstream's own logs may record it. That is outside Tent's control.

## Error log

Apache writes its error log, which also carries Tent's own messages and the [PHP diagnostics](#php-error-output), to the container's stderr (`docker logs`). The settings below are available in the `darthjee/tent` image from **1.5.0**. They configure the image, so they are not `configuration/` rules, and they have no effect on `dev_tent` or `tent-test`.

Apache's stock format appends `, referer: <value>`, query string included, to every line written while serving a request that sent that header: Tent's messages at any `LOG_LEVEL`, PHP notices and warnings, and Apache's own request-level messages. OAuth `code`/`state` or password-reset tokens in a callback URL would reach the logs that way. The default format leaves it out.

### `TENT_ERROR_LOG_FORMAT`

This environment variable selects a named preset, independently of `TENT_ACCESS_LOG_FORMAT`. It does not accept a format string; use a [drop-in file](#error-log-overrides) for a custom format.

| Value | Error-log line |
|-------|----------------|
| `safe` (default, also used when unset or empty) | Apache's stock fields without the `Referer` |
| `stock` | Apache's compiled-in format, with the `, referer: <value>` suffix |

`stock` reintroduces the `Referer` leak, query string included.

Any other value (values are case-sensitive) stops the container at startup, with exit code `1` and this message on stderr:

```text
TENT_ERROR_LOG_FORMAT: invalid preset '<value>' (accepted: safe, stock)
```

### Safe error format

```apache
ErrorLogFormat "[%{u}t] [%-m:%l] [pid %P:tid %{g}T] %7F: %E: [client\ %a] %M"
```

Apart from the removed suffix, each line is the one stock Apache prints: the time, module and level, process and thread id, source file (at `LogLevel debug` only), error status (when there is one), client address (on lines written for a request) and the message. Lines without a request, such as startup messages, have no `[client ...]` field, as with the stock format.

Each preset logs Tent's message for the same request, `GET /probe?token=SMOKE` with `Referer: http://x/?ref=LEAK`, as follows:

```text
# safe
[<time>] [php:notice] [pid <pid>:tid <tid>] [client <address>:<port>] [DEBUG] [404] - no rules matched \xe2\x80\x94 method: GET, uri: /probe

# stock
[<time>] [php:notice] [pid <pid>:tid <tid>] [client <address>:<port>] [DEBUG] [404] - no rules matched \xe2\x80\x94 method: GET, uri: /probe, referer: http://x/?ref=LEAK
```

### Error-log overrides

- An `ErrorLogFormat` in a [`/etc/apache2/tent.d/`](#drop-in-overrides) drop-in wins over both presets. A drop-in can only approximate Apache's compiled-in format, which has no `ErrorLogFormat` equivalent; use `TENT_ERROR_LOG_FORMAT=stock` for the real one. A drop-in format with `%{Referer}i` reintroduces the leak.
- An `ErrorLogFormat` inside a `VirtualHost` also wins, for that virtual host.
- A file of your own in `/etc/apache2/conf-enabled/` which sorts before `00-tent-error-log.conf` is overridden by it, since the last server-level `ErrorLogFormat` wins. Use `tent.d/` instead.
- An invalid `TENT_ERROR_LOG_FORMAT` value stops the container even when a drop-in is mounted.

The format does not reach lines Apache writes before it has read its configuration (they have no request, so no `Referer`), nor a PHP `error_log=/path` setting, with which PHP writes the file itself.

## Server identity

The `darthjee/tent` image does not advertise the versions of the software it runs on. These settings configure the image, so they are not `configuration/` rules. The development and test images (`darthjee/dev_tent` and `darthjee/tent-test`) do not have them.

| What the client receives | `darthjee/tent` image | Setting |
|--------------------------|-----------------------|---------|
| `X-Powered-By` header | Not added by Tent, on static files too | `expose_php = Off` in `/usr/local/etc/php/conf.d/tent.ini` |
| `Server` header | `Server: Apache` | `ServerTokens Prod` in `/etc/apache2/conf-enabled/zz-tent-0-server-identity.conf` |
| Footer of the error pages Apache generates | None | `ServerSignature Off` in the same file |

`Server: Apache` still names the software: `ServerTokens` cannot remove the header.

### Restoring the version details

Mount your own files to get the versions back. The Apache and PHP settings are independent, so use only the file you need.

**`Server` header and error page footer.** Mount a `*.conf` file in [`/etc/apache2/tent.d/`](#drop-in-overrides). For example, this `server-identity.conf`:

```apache
ServerTokens OS
ServerSignature On
```

With it, Tent sends `Server: Apache/2.4.x (Debian)`, and the error pages Apache generates end with a footer naming that version.

**`X-Powered-By` header.** Mount a file named `/usr/local/etc/php/conf.d/zz-<name>.ini`, as for any other [PHP setting](#overriding-the-defaults). For example, this `zz-expose-php.ini`:

```ini
expose_php = On
```

With it, Tent adds `X-Powered-By: PHP/8.4.x` to its responses, static files included, and the Apache startup line in the error log lists the PHP version.

With Docker Compose, to restore both:

```yaml
services:
  proxy:
    image: darthjee/tent:latest
    volumes:
      - ./proxy/apache/server-identity.conf:/etc/apache2/tent.d/server-identity.conf:ro
      - ./proxy/php/zz-expose-php.ini:/usr/local/etc/php/conf.d/zz-expose-php.ini:ro
```

With `docker run`, pass each entry with `-v`.

### Upstream headers

These settings cover only what the Tent container adds itself. They do not filter what your upstream backends send:

- An upstream `X-Powered-By` header is forwarded to the client unchanged. With `expose_php = On`, the response carries both Tent's line and the upstream one.
- An upstream `Server` header does not reach the client: Apache replaces it with its own value.

## Stray output

Tent sends the status, the headers and the body of a response once, at the end of the request. Output which reaches the client earlier stops PHP from sending the status and the headers: the client gets a `200` without the upstream headers, with that output in front of the body. Typical sources are an `echo` or `var_dump()` left in a middleware, a byte order mark or blank line before `<?php` in a configuration or extension file, and a warning printed by `display_errors`.

Tent's entry point, `index.php`, guards against this: it drops any output printed before the response is sent, so the status, headers and body come from the `Response`. The guard starts before Tent's classes, your `extension/loader.php` and your `configuration/configure.php` are loaded.

In the `discard` (default) and `log` modes, the guard also turns a [failed request](#failed-requests) into a `500` which carries no error message, and sets two PHP settings at runtime, on every request:

- `display_errors` is set to `0`, so PHP does not print its diagnostics;
- `log_errors` is set to `1` when it was off, so those diagnostics go to the [error log](#where-diagnostics-go).

The protection therefore does not depend on your PHP configuration or on the Docker image, and [source-tarball deployments](#source-tarball-deployments) get it too.

### `TENT_OUTPUT_GUARD`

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

### Log lines

In `log` mode, a request which printed stray output logs the number of bytes dropped and an excerpt of them. For example, when a middleware runs `echo "debug:\n";`, the `darthjee/tent` image writes to the [error log](#where-diagnostics-go):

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

### Headers already sent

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

### Failed requests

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

With `TENT_OUTPUT_GUARD=off`, Tent does none of this: PHP decides what the client receives, depending on `display_errors` (see [on a fatal error](#where-diagnostics-go)).

#### Failure log lines

Both the `discard` and the `log` modes write these lines to the [error log](#where-diagnostics-go). For example, when a middleware throws `new RuntimeException('marker')`, the `darthjee/tent` image writes PHP's own line followed by two lines from Tent (stack traces shortened here):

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

#### Error reporters

Error reporters set up in `configure.php` (Sentry, Bugsnag, or your own `set_exception_handler()` and `register_shutdown_function()` calls) keep working: PHP calls them as usual, and in a shutdown function `error_get_last()` still returns the fatal error which ended the request.

- **Exception handlers.** What the handler prints is dropped, and so are the status and the headers it sets: the client receives Tent's `500`. PHP considers the exception handled and does not log it, and Tent's only failure line, `request ended before the response was sent`, does not name it, so make sure your handler records the exception.
- **Shutdown functions.** They run after the guard's own handler, so what they print is **not** dropped: it is appended to the response (see below).

### What the guard does not cover

- **`flush()`** sends the status and the headers at once, before Tent has set them, even though the output itself stays buffered. Do not call it. A request which then succeeds loses the status and the headers of its `Response` (see [Headers already sent](#headers-already-sent)), and for one which fails, Tent cannot answer a `500`.
- **`header()`** calls made by your code take effect on successful requests, even after something was printed. This is not a supported way to set headers: put them on the `Response`.
- **Output produced before `index.php` runs**, such as PHP's startup warning for a request body larger than `post_max_size` when `display_errors` is on.
- **Shutdown functions registered by your code**, including any registered from `configure.php`. They run after the guard's handler, and what they print is appended to the response, of successful and failed requests alike. For example, the body of a failed request becomes `Internal Server Error[user shutdown output]`. Do not print from them.
- **`display_errors` turned back on by your code**, for example with `ini_set('display_errors', '1')`. After memory exhaustion, PHP then sends its error message to the client, with a `200`. Do not do that.
- **Fatal errors in a background refresh under PHP-FPM.** [`CacheStalenessMiddleware`](./middlewares.md#cachestalenessmiddleware) defers its refresh until after the response with `fastcgi_finish_request()`, and the guard does not see a fatal error raised there. The client is unaffected, and PHP's error log records it. Under `mod_php`, as in the `darthjee/tent` image, the refresh runs before the response is sent, so a fatal error in it fails the request like any other.

## PHP error output

The `darthjee/tent` image sets `display_errors = Off` and `log_errors = On` in `/usr/local/etc/php/conf.d/tent.ini`. A PHP warning, notice or deprecation is written to the log, so it does not change the status, the headers or the body of the response.

The development and test images (`darthjee/dev_tent` and `darthjee/tent-test`) do not use these settings. They keep `display_errors` on, so a diagnostic that is only logged in production is printed in their command output. For requests served through `index.php`, the [output guard](#stray-output) forces `display_errors` off (and `log_errors` on), unless `TENT_OUTPUT_GUARD=off`: their diagnostics go to the log instead of the response.

`display_errors` covers PHP diagnostics only. Output printed by your own files, such as a stray `echo`, or a byte order mark or blank line before `<?php`, is dropped by the [output guard](#stray-output).

### Where diagnostics go

Diagnostics go to the container's stderr (`docker logs` / `docker compose logs`), in the Apache error log. This is the same stream as Tent's own log messages.

| Prefix | What is logged with it |
|--------|------------------------|
| `[php:error]` (or higher) | Fatal errors, including uncaught exceptions |
| `[php:warn]` | Warnings |
| `[php:notice]` | Notices, and every message from Tent's `Logger` |
| `[php:info]` | Deprecations |

One example of each, plus a Tent `Logger` line (the third one). `<time>`, `<pid>`, `<tid>`, `<address>` and `<port>` replace values which change on every run:

```text
[<time>] [php:warn] [pid <pid>:tid <tid>] [client <address>:<port>] PHP Warning:  Undefined array key "user" in /var/www/html/extension/ExampleMiddleware.php on line 23
[<time>] [php:notice] [pid <pid>:tid <tid>] [client <address>:<port>] PHP Notice:  Only variables should be passed by reference in /var/www/html/extension/ExampleMiddleware.php on line 24
[<time>] [php:notice] [pid <pid>:tid <tid>] [client <address>:<port>] [DEBUG] [404] - upstream response \xe2\x80\x94 method: GET, uri: /users, upstream: http://api:80/users
[<time>] [php:info] [pid <pid>:tid <tid>] [client <address>:<port>] PHP Deprecated:  strlen(): Passing null to parameter #1 ($string) of type string is deprecated in /var/www/html/extension/ExampleMiddleware.php on line 25
[<time>] [php:error] [pid <pid>:tid <tid>] [client <address>:<port>] PHP Fatal error:  Allowed memory size of 134217728 bytes exhausted (tried to allocate 1073745920 bytes) in /var/www/html/extension/ExampleMiddleware.php on line 16
```

- Deprecations are included because the image sets `LogLevel warn php:info`. With Apache's `LogLevel warn` alone, they are dropped.
- Tent's `Logger` lines use `[php:notice]` whatever their own level is. That level (`[DEBUG]`, `[INFO]`, `[WARN]` or `[ERROR]`) is part of the message. `LOG_LEVEL` filters these lines only; it does not filter PHP diagnostics.
- Apache escapes non-ASCII characters and line breaks. In the example, `\xe2\x80\x94` is a dash. The stack trace of an uncaught exception stays on one line, with `\n` between its parts.
- On a fatal error, uncaught exceptions included, what the client receives depends on [`TENT_OUTPUT_GUARD`](#tent_output_guard):
  - `discard` (the default) and `log`: the [`500` of a failed request](#failed-requests), with the body `Internal Server Error`, whatever `display_errors` was configured to. This requires the headers to be still unsent; stray output dropped by the guard does not count as sent.
  - `off`: PHP decides, depending on `display_errors`, provided nothing was printed before the error. With `Off` (the production image), a `500` with an empty body. With `On`, a `200` with PHP's error message in the body.

Command-line PHP inside the image writes its diagnostics to stderr, and the script output stays on stdout. With `docker run`, that stderr is part of the container's logs. With `docker exec` (or `docker compose exec`), it goes to your terminal session and not to `docker logs`.

### Overriding the defaults

**PHP settings.** Mount a file named `/usr/local/etc/php/conf.d/zz-<name>.ini`. PHP reads it after `tent.ini`, so the settings in your file win and all the others keep the image values. A file whose name sorts before `tent.ini`, such as `custom.ini`, cannot override what `tent.ini` sets.

For example, to print diagnostics in the response while you debug, use this `zz-local.ini` and set [`TENT_OUTPUT_GUARD=off`](#tent_output_guard). The variable is what keeps `display_errors = On` effective: in the `discard` and `log` modes the output guard turns `display_errors` off again on every request.

```ini
display_errors = On
```

```yaml
services:
  proxy:
    image: darthjee/tent:latest
    environment:
      - TENT_OUTPUT_GUARD=off
    volumes:
      - ./proxy/php/zz-local.ini:/usr/local/etc/php/conf.d/zz-local.ini:ro
```

Do not use these settings in production: a diagnostic then turns the response into a `200` without its headers, with the message in the body, and [failed requests](#failed-requests) are no longer answered with Tent's `500`.

> **Warning:** do not bind-mount a file over `/usr/local/etc/php/conf.d/tent.ini`. It replaces the whole production configuration and silently turns `display_errors` back on. It also turns `log_errors` off, so PHP diagnostics no longer reach stderr, and the upload limits return to PHP's defaults unless your file sets them. The [output guard](#stray-output) overrides `display_errors` and `log_errors` for requests served through `index.php`, but not in `off` mode, in command-line PHP or for errors raised before it starts. Use a `zz-<name>.ini` file instead.

**Log level.** Mount a `*.conf` file with a `LogLevel` directive in `/etc/apache2/tent.d/`, the same folder used for the access-log [drop-in files](#drop-in-overrides). It is read after the image's level. For example, this `log-level.conf` stops logging deprecations:

```apache
LogLevel warn
```

Mount it with `-v ./log-level.conf:/etc/apache2/tent.d/log-level.conf:ro`.

- A level without a module name, as above, also replaces the image's `php:info`. To change the general level and keep deprecations, repeat it: `LogLevel <level> php:info`.
- Without `php:info`, a level above `warn`, such as `error`, also hides PHP warnings. It does not hide `[php:notice]` lines, which Apache always writes to this log. Use `LOG_LEVEL` to reduce Tent's own messages.

### Log access and rotation

- **Restrict access to the logs.** Diagnostics may include server paths and request data: error messages, upstream URLs, the client address, the request line of malformed requests Apache rejects (query string included) and, in the stack trace of an uncaught exception, argument values. Setups that restore Apache's stock [error-log format](#error-log) also log the `Referer` header, query string included. `LOG_LEVEL` does not remove PHP's own lines, error messages included.
- **Configure log rotation.** Docker's default `json-file` logging driver does not rotate logs. A client which can trigger a warning on every request produces at least one log line per request, which can fill the host disk.

With `docker run`:

```bash
docker run --log-driver json-file --log-opt max-size=10m --log-opt max-file=3 darthjee/tent:latest
```

With Docker Compose:

```yaml
services:
  proxy:
    image: darthjee/tent:latest
    logging:
      driver: json-file
      options:
        max-size: "10m"
        max-file: "3"
```

Both limits apply to all the container's output: the access log on stdout and the error log on stderr.

### Source-tarball deployments

A deployment from `tent-<tag>-source.tar.gz`, without Docker, does not get the image's configuration. Set these values in your PHP configuration:

```ini
display_errors = Off
log_errors = On
```

Also use an error log level which keeps deprecations. Under Apache with `mod_php`:

```apache
LogLevel warn php:info
```

The [output guard](#stray-output) does not depend on these settings: stray output is discarded, and [failed requests](#failed-requests) are answered with a `500`, with no configuration. The settings above still matter in `off` mode and for errors raised before the guard starts.

#### Environment variables

[`TENT_OUTPUT_GUARD`](#tent_output_guard) and `LOG_LEVEL` are environment variables. A web server started by a service manager such as systemd does not inherit the variables of your shell, so set them in the place which matches your setup:

- **Apache with `mod_php`**: use `SetEnv` in the virtual host, or in the `.htaccess` file shipped in the tarball (which requires `AllowOverride FileInfo`).

  ```apache
  SetEnv TENT_OUTPUT_GUARD log
  SetEnv LOG_LEVEL info
  ```

- **Apache with `mod_php`, on Debian or Ubuntu**: alternatively, export them in `/etc/apache2/envvars` and restart Apache.

  ```bash
  export TENT_OUTPUT_GUARD=log
  export LOG_LEVEL=info
  ```

- **PHP-FPM**: the pool does not pass the process environment to PHP by default (`clear_env = yes`). Declare the variables in the pool configuration, or send them from Apache with `SetEnv` when it uses `proxy_fcgi`.

  ```ini
  env[TENT_OUTPUT_GUARD] = log
  env[LOG_LEVEL] = info
  ```

If `TENT_OUTPUT_GUARD` never reaches PHP, the safe default, `discard`, applies. If `LOG_LEVEL` never reaches PHP, its default, `debug`, applies, and that includes the [excerpt](#log-lines) in `log` mode and the [failure message](#failure-log-lines) in both `discard` and `log` modes.

### Upgrade note

When you upgrade a `darthjee/tent` image which did not have these settings:

- **Responses are no longer corrupted by PHP diagnostics.** A request which raised a warning now returns the real upstream status and headers (before, it returned a `200` with the headers dropped and the warning in the body). A request which hits a fatal error now returns a `500` (before, a `200` with the error text). See [Failed requests](#failed-requests) for its headers and body.
- **New lines on stderr.** PHP diagnostics now appear as `[php:*]` lines (`[php:error]`, `[php:warn]`, `[php:notice]` and, for deprecations, `[php:info]`). They may trigger log alerts. Tent's own `[php:notice]` lines were already there. Configure log rotation.
- **Do not bind-mount over `tent.ini`.** If you mount your own `/usr/local/etc/php/conf.d/tent.ini`, for example to change the upload limits, move your settings to a `zz-<name>.ini` file in the same folder. Otherwise `display_errors` stays on.
- **Command-line diagnostics moved from stdout to stderr.**
- **The development and test images are unchanged** by these settings.

When you upgrade from a version without the [output guard](#stray-output), with the Docker images or the source tarball:

- **Stray output is now discarded by default; set `TENT_OUTPUT_GUARD=off` to restore the previous behaviour.** This affects debugging with `echo` or `var_dump()`, warnings printed by `display_errors`, and custom code which prints and then calls `exit`, or writes straight to the output.

When you upgrade from a version which did not answer [failed requests](#failed-requests) with a `500`, with the Docker images or the source tarball (`TENT_OUTPUT_GUARD=off` disables this, along with the rest of the output guard):

- **`exit` and `die` now fail the request.** Custom code which ends the request itself, such as a redirect with `header()` followed by `exit`, or a preflight request answered in `configure.php`, now gets a `500` without its headers. Return a `Response` instead, for example from a middleware with `$request->setResponse()`.
- **Custom exception handlers no longer shape the response.** The status, headers and body set by a `set_exception_handler()` handler are replaced by Tent's `500`.
- **Fatal errors return a different response:** the body `Internal Server Error` with `Cache-Control: no-store`, instead of an empty body or PHP's error text.
- **`display_errors` is forced off** and `log_errors` on. In the development and test images, diagnostics move from the response to the log.
- **New lines on stderr.** Each failed request writes an [`[ERROR]` line](#failure-log-lines), even with `LOG_LEVEL=error`. It may trigger log alerts.

When you upgrade a `darthjee/tent` image which did not have the [server identity](#server-identity) settings:

- **`Server` and `X-Powered-By` change.** Monitoring, tests or scripts which read them now see `Server: Apache`, and no `X-Powered-By` from Tent.
- **Apache's error pages lose their version footer.**
- **The PHP version is gone from the Apache startup line** (`AH00163: ... configured`) in the error log. The Apache version and `(Debian)` remain.
- **More of your `tent.d` files applies.** A line which a distribution file used to override, such as `TraceEnable`, now takes effect. Remove the line if you do not want that.
- **Check your own `conf-enabled` files.** A file in `/etc/apache2/conf-enabled/` which sets `ServerTokens` or `ServerSignature`, and whose name sorts between `security.conf` and `zz-tent-0-server-identity.conf`, no longer wins. Move the setting to `/etc/apache2/tent.d/`.
- **Images built `FROM darthjee/tent` inherit all of this.**
- **To restore the previous values**, with the files described in [Restoring the version details](#restoring-the-version-details):

  | Previous value | Setting | Where |
  |----------------|---------|-------|
  | `Server: Apache/2.4.x (Debian)` | `ServerTokens OS` | A `*.conf` file in `/etc/apache2/tent.d/` |
  | Error page footer | `ServerSignature On` | A `*.conf` file in `/etc/apache2/tent.d/` |
  | `X-Powered-By`, and the PHP version in the startup line | `expose_php = On` | A `zz-<name>.ini` file in `/usr/local/etc/php/conf.d/` |

- **The development and test images are unchanged** by these settings.

[← Back to How to Use darthjee/tent](../how-to-use-tent.md)
