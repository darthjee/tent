# Reference

## Container paths

| Path inside container          | Purpose                                      |
|--------------------------------|----------------------------------------------|
| `/var/www/html/configuration/` | PHP rule files (mount your config here)      |
| `/var/www/html/static/`        | Static files served by `StaticFileHandler`   |
| `./cache` (default, relative)  | File cache written by `FileCacheMiddleware`  |
| `/etc/apache2/tent.d/`         | Apache overrides (`*.conf`; mount a file or a directory), for example for the [access log](#access-log), the [PHP log level](#overriding-the-defaults) and the [server identity](#server-identity). Loads last in `conf-enabled`, so it wins over `TENT_ACCESS_LOG_FORMAT`, the image's other Apache settings and the distribution's `conf-enabled` settings |
| `/usr/local/etc/php/conf.d/tent.ini` | Production PHP settings shipped by the `darthjee/tent` image. Do not mount over it; add a [`zz-*.ini` file](#overriding-the-defaults) |
| `/etc/apache2/conf-enabled/00-tent-0-php-log-level.conf` | Log level shipped by the `darthjee/tent` image (`LogLevel warn php:info`). Override it through `/etc/apache2/tent.d/` |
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

Tent loads every `*.conf` file in `/etc/apache2/tent.d/` last in Apache's `conf-enabled`, after both the image's and the distribution's files. So **a drop-in always wins** over `TENT_ACCESS_LOG_FORMAT`, the image's [log level](#overriding-the-defaults) and [server identity](#server-identity), and the distribution's `conf-enabled` settings.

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
- **Apache error log** (stderr): neither the presets nor `LogFormat` change it. Apache appends `referer: <value>`, query string included, to the error-log lines written while serving a request that sent that header. This includes the [PHP diagnostics](#php-error-output) and the messages Tent writes at any `LOG_LEVEL`.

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

Tent's entry point, `index.php`, guards against this: it drops any output printed before the response is sent, so the status, headers and body come from the `Response`. The guard starts before Tent's classes, your `extension/loader.php` and your `configuration/configure.php` are loaded. It works with any `display_errors` value and does not depend on the Docker image, so [source-tarball deployments](#source-tarball-deployments) get the same protection.

### `TENT_OUTPUT_GUARD`

This environment variable selects the mode of the guard.

| Value | Stray output |
|-------|--------------|
| `discard` (default, also used when unset, empty or blank) | Dropped silently |
| `log` | Dropped and [reported in the log](#log-lines) |
| `off` | Not guarded: it reaches the client and can cost the response its status and headers. Use it only while debugging |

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
- Nothing is logged when there was no stray output. The lines do not say which file printed it.
- The lines are also written when the request ends with an uncaught exception. They are not written when it ends with `exit` or `die`, or with a fatal error which is not an exception (such as memory exhaustion or the execution time limit).
- If your code closes the guard's buffer (for example, with an `ob_end_clean()` which has no matching `ob_start()`), whatever is printed afterwards reaches the client, and `log` mode writes:

```text
[WARN] OutputGuard buffer was closed before the response was sent; stray output may have reached the client
```

> **Warning:** the excerpt may contain sensitive data. A `var_dump()` of a request or of the configuration can print `Authorization` headers, cookies or credentials. The excerpt is logged at `debug` level, and `LOG_LEVEL` defaults to `debug`. Set `LOG_LEVEL=info` or higher to remove it: with `info` or `warn`, the byte-count line stays. With `error`, none of the guard's lines are written, the unknown-value warning included. `LOG_LEVEL` values are lowercase.

### What the guard does not cover

- **`flush()`** sends the status and the headers at once, before Tent has set them, even though the output itself stays buffered. Do not call it.
- **`header()`** calls made by your code take effect, even after something was printed. This is not a supported way to set headers: put them on the `Response`.
- **`exit` and `die`** end the request before Tent sends the response. The client receives an empty body, and whatever was printed is dropped.
- **Output produced before `index.php` runs**, such as PHP's startup warning for a request body larger than `post_max_size` when `display_errors` is on.
- **Errors which stop the request.** See what the client receives [on a fatal error](#where-diagnostics-go).

## PHP error output

The `darthjee/tent` image sets `display_errors = Off` and `log_errors = On` in `/usr/local/etc/php/conf.d/tent.ini`. A PHP warning, notice or deprecation is written to the log, so it does not change the status, the headers or the body of the response.

The development and test images (`darthjee/dev_tent` and `darthjee/tent-test`) do not use these settings. They keep `display_errors` on, so a diagnostic that is only logged in production is printed in their command output. In responses served through `index.php`, the [output guard](#stray-output) drops printed warnings, notices and deprecations, unless `TENT_OUTPUT_GUARD=off`.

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
- On a fatal error, uncaught exceptions included, what the client receives depends on `display_errors`, provided nothing was sent before the error. Stray output dropped by the [output guard](#stray-output) does not count as sent.
  - `display_errors = Off` (the production image): a `500` with an empty body.
  - `display_errors = On`: the status stays `200`. The body is empty in some cases, such as the execution time limit, but holds PHP's error message for an uncaught exception or `Error` (for example, a call to an undefined function) and for memory exhaustion. The `500` for this case is tracked in [issue #340](https://github.com/darthjee/tent/issues/340).

Command-line PHP inside the image writes its diagnostics to stderr, and the script output stays on stdout. With `docker run`, that stderr is part of the container's logs. With `docker exec` (or `docker compose exec`), it goes to your terminal session and not to `docker logs`.

### Overriding the defaults

**PHP settings.** Mount a file named `/usr/local/etc/php/conf.d/zz-<name>.ini`. PHP reads it after `tent.ini`, so the settings in your file win and all the others keep the image values. A file whose name sorts before `tent.ini`, such as `custom.ini`, cannot override what `tent.ini` sets.

For example, to print diagnostics in the response while you debug, use this `zz-local.ini` and set [`TENT_OUTPUT_GUARD=off`](#tent_output_guard). Without the variable, the output guard drops warnings, notices and deprecations from the response.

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

Do not use these settings in production: a diagnostic then turns the response into a `200` without its headers, with the message in the body.

> **Warning:** do not bind-mount a file over `/usr/local/etc/php/conf.d/tent.ini`. It replaces the whole production configuration and silently turns `display_errors` back on. It also turns `log_errors` off, so PHP diagnostics no longer reach stderr, and the upload limits return to PHP's defaults unless your file sets them. Use a `zz-<name>.ini` file instead.

**Log level.** Mount a `*.conf` file with a `LogLevel` directive in `/etc/apache2/tent.d/`, the same folder used for the access-log [drop-in files](#drop-in-overrides). It is read after the image's level. For example, this `log-level.conf` stops logging deprecations:

```apache
LogLevel warn
```

Mount it with `-v ./log-level.conf:/etc/apache2/tent.d/log-level.conf:ro`.

- A level without a module name, as above, also replaces the image's `php:info`. To change the general level and keep deprecations, repeat it: `LogLevel <level> php:info`.
- Without `php:info`, a level above `warn`, such as `error`, also hides PHP warnings. It does not hide `[php:notice]` lines, which Apache always writes to this log. Use `LOG_LEVEL` to reduce Tent's own messages.

### Log access and rotation

- **Restrict access to the logs.** Diagnostics may include server paths and request data: error messages, upstream URLs, the client address, the `Referer` header (query string included) and, in the stack trace of an uncaught exception, argument values.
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

The [output guard](#stray-output) does not depend on these settings: stray output is discarded with no configuration.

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

If `TENT_OUTPUT_GUARD` never reaches PHP, the safe default, `discard`, applies. If `LOG_LEVEL` never reaches PHP, its default, `debug`, applies, and that includes the [excerpt](#log-lines) in `log` mode.

### Upgrade note

When you upgrade a `darthjee/tent` image which did not have these settings:

- **Responses are no longer corrupted by PHP diagnostics.** A request which raised a warning now returns the real upstream status and headers (before, it returned a `200` with the headers dropped and the warning in the body). A request which hits a fatal error now returns a `500` with an empty body (before, a `200` with the error text).
- **New lines on stderr.** PHP diagnostics now appear as `[php:*]` lines (`[php:error]`, `[php:warn]`, `[php:notice]` and, for deprecations, `[php:info]`). They may trigger log alerts. Tent's own `[php:notice]` lines were already there. Configure log rotation.
- **Do not bind-mount over `tent.ini`.** If you mount your own `/usr/local/etc/php/conf.d/tent.ini`, for example to change the upload limits, move your settings to a `zz-<name>.ini` file in the same folder. Otherwise `display_errors` stays on.
- **Command-line diagnostics moved from stdout to stderr.**
- **The development and test images are unchanged** by these settings.

When you upgrade from a version without the [output guard](#stray-output), with the Docker images or the source tarball:

- **Stray output is now discarded by default; set `TENT_OUTPUT_GUARD=off` to restore the previous behaviour.** This affects debugging with `echo` or `var_dump()`, warnings printed by `display_errors`, and custom code which prints and then calls `exit`, or writes straight to the output.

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
