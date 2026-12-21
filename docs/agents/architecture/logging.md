# Logging

## Logger (`source/source/lib/log/`)

| Class | Purpose |
|-------|---------|
| `Logger` | Static facade — call `Logger::debug()`, `Logger::info()`, `Logger::warn()`, `Logger::error()` from any production code |
| `LoggerInstance` | Default implementation; reads `LOG_LEVEL` env var on construction and filters messages below the threshold |
| `NullLoggerInstance` | Silent test double; inject via `Logger::setInstance(new NullLoggerInstance())` in `setUp()` |

`LOG_LEVEL` accepted values (ascending precedence): `debug`, `info`, `warn`, `error`. Default: `debug` (log everything).

`LOG_LEVEL` also filters the lines `OutputGuard` writes through `Logger` (see `TENT_OUTPUT_GUARD` under [`OutputGuard`](request-lifecycle.md#outputguard-sourcesourcelibserviceoutputguardphp)); it never changes whether stray output is discarded or a failed request is answered with a 500.

### Debug log messages

When `LOG_LEVEL=debug`, Tent emits `Logger::debug()` calls with a standardized `[status] - reason` format.

| Cause | Log message format | Source |
|-------|--------------------|--------|
| No rules matched the request | `[404] - no rules matched — method: <METHOD>, uri: <URI>` | `RequestProcessor::getRequestHandler()` |
| Static file not found or path is a directory | `[404] - static file not found — uri: <URI>, resolved path: <ABSOLUTE_PATH>` | `StaticFileHandler::processsRequest()` |
| Response from upstream proxy | `[<STATUS>] - upstream response — method: <METHOD>, uri: <URI>, upstream: <UPSTREAM_URL>` | `ProxyRequestHandler::processsRequest()` |
| Response served from file cache | `[<STATUS>] - serving from cache — uri: <URI>` | `FileCacheMiddleware::processRequest()` |

Note: the proxy and cache entries log for **every** response status, not just 404.

In the upstream proxy entry, `<UPSTREAM_URL>` is the upstream base URL plus the request path, **without the query string** (query strings may carry credentials). The upstream request itself still forwards the query string.

### Apache access log

The Apache access log is a separate stream from the PHP `Logger`. Apache writes it after PHP returns, so neither `LOG_LEVEL` nor any PHP class or `configuration/` rule affects it. It is configured by the published `darthjee/tent` image:

- `TENT_ACCESS_LOG_FORMAT` selects a named preset: `safe` (default when unset or empty; no query string, no `Referer`) or `combined` (the stock Debian format). Any other value stops Apache from starting.
- `*.conf` files mounted under `/etc/apache2/tent.d/` are included last in `conf-enabled`, by `zz-tent-1-overrides.conf` (source: `dockerfiles/tent/apache/zz-tent-1-overrides.conf`). A drop-in therefore always wins over the variable, and over the image's and the distribution's other `conf-enabled` settings.

See the [Tent reference guide](../../guides/tent/reference.md) for the consumer-facing documentation.

### Apache error log

Apache's stock error-log format appends `, referer: <value>` (query string included) to every line with a request context, `Logger` output and PHP diagnostics included. The published `darthjee/tent` image replaces it:

- `TENT_ERROR_LOG_FORMAT` selects a named preset: `safe` (default when unset or empty; Apache's stock fields without the `Referer`) or `stock` (Tent sets no `ErrorLogFormat`, so Apache uses its compiled-in format). Any other value stops Apache from starting. It is validated in `dockerfiles/tent/apache/envvars-tent.sh`, next to `TENT_ACCESS_LOG_FORMAT`.
- The format lives in `/etc/apache2/conf-enabled/00-tent-error-log.conf` (source: `dockerfiles/tent/apache/00-tent-error-log.conf`), which must sort before `zz-tent-1-overrides.conf` so a `tent.d/` drop-in setting `ErrorLogFormat` still wins.
- Rule: apart from the removed suffix, every line must be byte-for-byte what stock Apache prints (stock prints `[pid N:tid N]` even under `mpm_prefork`, hence `%{g}T`). `check_error_log` in `scripts/build_docker_image.sh` enforces it by comparing the `safe` and `stock` lines of the same request and of the AH00163 startup line, so a base-image change to the stock format fails the build.

See [Error log](../../guides/tent/reference/error-log.md#error-log) in the reference guide for the consumer-facing documentation.

### PHP error output

`ResponseSender` emits status and headers only after the whole pipeline has run, so a PHP diagnostic printed during a request would corrupt the response: body prefixed, headers dropped, status forced to 200. `OutputGuard` prevents this in code; as a second layer, the published `darthjee/tent` image logs diagnostics instead of displaying them:

- `/usr/local/etc/php/conf.d/tent.ini` (source: `dockerfiles/tent/php/tent.ini`) sets `display_errors = Off`, `log_errors = On`, `expose_php = Off` (see [Server identity](#server-identity)) and the upload limits. `error_log` is left unset, so under mod_php engine diagnostics go to the Apache error log, which is linked to stderr. That is the same stream as the PHP `Logger`'s `error_log()` output. The line format of that log is set by `00-tent-error-log.conf` (see [Apache error log](#apache-error-log)).
- `/etc/apache2/conf-enabled/00-tent-0-php-log-level.conf` (source: `dockerfiles/tent/apache/00-tent-0-php-log-level.conf`) sets `LogLevel warn php:info`. Without it, deprecations are dropped. The file name must sort before `zz-tent-1-overrides.conf`, which includes `tent.d`, so that a drop-in there can still override the level.

| Prefix on stderr | What is logged with it |
|------------------|------------------------|
| `[php:error]` (or higher) | Fatal errors, including uncaught exceptions |
| `[php:warn]` | Warnings |
| `[php:notice]` | Notices, and every `Logger` message, whatever its own level |
| `[php:info]` | Deprecations |

`LOG_LEVEL` filters only Tent's own messages, never engine diagnostics.

Consumers override PHP settings with a `/usr/local/etc/php/conf.d/zz-<name>.ini` file (mounting over `tent.ini` replaces the whole production configuration) and the log level with a `*.conf` file in `/etc/apache2/tent.d/`.

**Development and production differ on purpose.** `dev_tent-base`, `dev_tent` and `tent-test` do not use these settings and keep `display_errors` on, for local debugging and PHPUnit output (for requests served through `index.php`, `OutputGuard` turns it off at runtime unless `TENT_OUTPUT_GUARD=off`). `scripts/build_docker_image.sh` checks both sides when it verifies `tent`, `tent-test` and `dev_tent-base`; for `tent` it also checks the log-level file and runs a request which raises a warning and a deprecation. The [end-to-end harness](../dev-app.md#end-to-end-harness-production-image) relies on this divergence: its `dev_tent-base` services run with `display_errors` on deliberately, as the negative control and to show `OutputGuard` working on its own.

**Beyond the image:** these settings cover only PHP diagnostics in the published image. Other stray output (a stray `echo`, a byte order mark), and source-tarball deployments, which use their own PHP configuration, are covered by [`OutputGuard`](request-lifecycle.md#outputguard-sourcesourcelibserviceoutputguardphp).

See [PHP error output](../../guides/tent/reference/php-error-output.md#php-error-output) in the reference guide for the consumer-facing documentation.

### Server identity

The published `darthjee/tent` image does not advertise its software versions:

- `expose_php = Off` in `tent.ini` stops mod_php from adding `X-Powered-By` to any response, static files included, since every request goes through `index.php`.
- `/etc/apache2/conf-enabled/zz-tent-0-server-identity.conf` (source: `dockerfiles/tent/apache/zz-tent-0-server-identity.conf`) sets `ServerTokens Prod` (`Server: Apache`) and `ServerSignature Off` (no version footer on Apache's own error pages).

Apache includes `conf-enabled/*.conf` in alphabetical order, so the file names carry the ordering. The identity file must sort after the distribution's `security.conf`, which sets `ServerTokens OS` and `ServerSignature On`, and before `zz-tent-1-overrides.conf`, so that a `tent.d` drop-in can restore either value.

Headers sent by upstream backends are not filtered, `X-Powered-By` included; only `Server` is replaced by Apache with its own value. The `dev_tent`, `dev_tent-base` and `tent-test` images do not have these settings.

`scripts/build_docker_image.sh` checks them when it verifies the `tent` image only: `expose_php` is off, and real requests show the expected headers and error page, both by default and with a `tent.d` override. The [end-to-end harness](../dev-app.md#end-to-end-harness-production-image) does not check them and keeps ignoring `Server` and `X-Powered-By`.

See [Server identity](../../guides/tent/reference/server-identity.md#server-identity) in the reference guide for the consumer-facing documentation.

[← Back to Architecture](../architecture.md)
