# Overview

## Container paths

| Path inside container          | Purpose                                      |
|--------------------------------|----------------------------------------------|
| `/var/www/html/configuration/` | PHP rule files (mount your config here)      |
| `/var/www/html/static/`        | Static files served by `StaticFileHandler`   |
| `./cache` (default, relative)  | File cache written by `FileCacheMiddleware`  |
| `/etc/apache2/tent.d/`         | Apache overrides (`*.conf`; mount a file or a directory), for example for the [access log](./access-log.md#access-log), the [error log](./error-log.md#error-log), the [PHP log level](./php-error-output.md#overriding-the-defaults) and the [server identity](./server-identity.md#server-identity). Loads last in `conf-enabled`, so it wins over `TENT_ACCESS_LOG_FORMAT`, `TENT_ERROR_LOG_FORMAT`, the image's other Apache settings and the distribution's `conf-enabled` settings |
| `/usr/local/etc/php/conf.d/tent.ini` | Production PHP settings shipped by the `darthjee/tent` image. Do not mount over it; add a [`zz-*.ini` file](./php-error-output.md#overriding-the-defaults) |
| `/etc/apache2/conf-enabled/00-tent-0-php-log-level.conf` | Log level shipped by the `darthjee/tent` image (`LogLevel warn php:info`). Override it through `/etc/apache2/tent.d/` |
| `/etc/apache2/conf-enabled/00-tent-error-log.conf` | [Error-log format](./error-log.md#error-log) shipped by the `darthjee/tent` image (no `Referer`). Override it through `/etc/apache2/tent.d/` |
| `/etc/apache2/conf-enabled/zz-tent-0-server-identity.conf` | [Server identity](./server-identity.md#server-identity) shipped by the `darthjee/tent` image (`ServerTokens Prod`, `ServerSignature Off`). Override it through `/etc/apache2/tent.d/` |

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

[← Back to Reference](../reference.md)
