# Request Handlers

This guide explains the available `RequestHandler` types in Tent, when to use each one, and which options they support.

## Table of Contents

- [Overview](#overview)
- [Which Handler Should I Use?](#which-handler-should-i-use)
- [DefaultProxyRequestHandler (`default_proxy`)](#defaultproxyrequesthandler-default_proxy)
- [ProxyRequestHandler (`proxy`)](#proxyrequesthandler-proxy)
- [Upstream failures and timeouts](#upstream-failures-and-timeouts)
- [StaticFileHandler (`static`)](#staticfilehandler-static)
- [Using `class` Instead of `type`](#using-class-instead-of-type)
- [Middleware Order](#middleware-order)
- [Output](#output)
- [MissingRequestHandler (404 Fallback)](#missingrequesthandler-404-fallback)

---

## Overview

Tent resolves handlers through `RequestHandler::build()`.

Supported handler `type` values are:

- `default_proxy`
- `proxy`
- `static`

You can also provide a custom handler class via the `class` key.

---

## Which Handler Should I Use?

- Use **`default_proxy`** for standard backend proxy rules.
- Use **`proxy`** only when you need full control of middleware behavior.
- Use **`static`** to serve files from a directory.

In most proxy scenarios, `default_proxy` should be your default choice.

---

## DefaultProxyRequestHandler (`default_proxy`)

`DefaultProxyRequestHandler` is the recommended proxy handler.

It automatically adds:

1. `RenameHeaderMiddleware('Host', 'X-Forwarded-Host')`
2. `SetHeadersMiddleware(['Host' => <configured host>])`
3. `FilterQueryParamsMiddleware(...)` (only when `filter_query_params` is configured)
4. `FileCacheMiddleware(...)` (unless cache is disabled)

### Options

| Option | Type | Required | Default | Description |
|---|---|---|---|---|
| `host` | `string` | Yes | — | Backend host used for proxying |
| `cache` | `string \| false` | No | `'./cache'` | Cache directory, or `false` to disable cache |
| `cacheCodes` | `array` | No | `['2xx']` | Status codes/patterns used by `StatusCodeMatcher` in cache middleware |
| `skip_cache_header` | `string` | No | — | Request header name that bypasses cache read/write when present |
| `require_cache_header` | `string` | No | — | Response header name required for a response to be cached (checked on the response only) |
| `filter_query_params` | `array` | No | — (middleware not added) | Filters incoming query params; see `filter_query_params` example below |
| `mode` | `string` | No | `'deny'` | Either `'deny'` or `'allow'`, controlling how the header-filtering options below are interpreted. Invalid values throw `\InvalidArgumentException` |
| `excluded_headers` | `array` | No | `Set-Cookie`, `Set-Cookie2`, `WWW-Authenticate`, `Proxy-Authenticate` | *(deny mode)* Full override of the headers stripped from cache storage |
| `additional_excluded_headers` | `array` | No | — | *(deny mode)* Always merged on top of the resolved `excluded_headers` list |
| `allowed_headers` | `array` | No | — | *(allow mode)* Explicit, complete list of the only headers kept in cache storage. Required and non-empty when `mode` is `'allow'` |
| `connect_timeout` | `int` (seconds) | No | `5` | Maximum time to establish the connection to the backend (`CURLOPT_CONNECTTIMEOUT`). Must be a non-negative integer (otherwise `\InvalidArgumentException`); `0` disables the timeout |
| `timeout` | `int` (seconds) | No | `30` | Maximum total time for the whole upstream request (`CURLOPT_TIMEOUT`). Must be a non-negative integer (otherwise `\InvalidArgumentException`); `0` disables the timeout |

### Example: Default proxy with built-in cache

```php
Configuration::buildRule([
    'handler' => [
        'type' => 'default_proxy',
        'host' => 'http://api:80'
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/persons', 'type' => 'exact']
    ]
]);
```

### Example: Disable cache

```php
Configuration::buildRule([
    'handler' => [
        'type' => 'default_proxy',
        'host' => 'http://api:80',
        'cache' => false
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/persons', 'type' => 'exact']
    ]
]);
```

### Example: Custom cache location and status code match

```php
Configuration::buildRule([
    'handler' => [
        'type' => 'default_proxy',
        'host' => 'http://api:80',
        'cache' => './cache/api',
        'cacheCodes' => [200, 301]
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/persons', 'type' => 'exact']
    ]
]);
```

### Example: Bypass cache with a request header

```php
Configuration::buildRule([
    'handler' => [
        'type' => 'default_proxy',
        'host' => 'http://api:80',
        'cache' => './cache/api',
        'skip_cache_header' => 'X-Skip-Cache'
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/persons', 'type' => 'exact']
    ]
]);
```

### Example: Require a header before caching

```php
Configuration::buildRule([
    'handler' => [
        'type' => 'default_proxy',
        'host' => 'http://api:80',
        'cache' => './cache/api',
        'require_cache_header' => 'X-Cache-Allow'
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/persons', 'type' => 'exact']
    ]
]);
```

`require_cache_header` only checks the **response**: a response is only written to cache when the configured header is present in it. It never checks the request.

### Example: Combine skip and require cache headers

```php
Configuration::buildRule([
    'handler' => [
        'type' => 'default_proxy',
        'host' => 'http://api:80',
        'cache' => './cache/api',
        'skip_cache_header'    => 'X-Skip-Cache',   // presence in request OR response → don't cache
        'require_cache_header' => 'X-Cache-Allow'   // absence in response → don't cache (response-only)
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/persons', 'type' => 'exact']
    ]
]);
```

When both options are configured and both headers are found in the response, the response is **not** cached — `skip_cache_header` wins.

### Example: Filter query parameters

```php
Configuration::buildRule([
    'handler' => [
        'type' => 'default_proxy',
        'host' => 'http://api:80',
        'filter_query_params' => [
            'params' => ['id', 'page'],
            'mode' => 'allow' // optional, defaults to 'allow'
        ]
    ],
    'matchers' => [
         ['method' => 'GET', 'uri' => '.json', 'type' => 'ends_with']
    ]
]);
```

`filter_query_params` is passed straight through to `FilterQueryParamsMiddleware::build()`. Its `mode` can be `'allow'` (default — only the listed `params` are kept) or `'deny'` (the listed `params` are removed and everything else is kept); any other value throws `\InvalidArgumentException`. Filtering runs **before** the cache middleware, so the cache key (via `QueryRequestHasher`) reflects the already-filtered query string.

### Example: Exclude headers from cache storage

Out of the box, with zero configuration, a curated list of dangerous headers (`Set-Cookie`, `Set-Cookie2`, `WWW-Authenticate`, `Proxy-Authenticate`) is never stored in the cache — this prevents a session cookie (or similar) received by one client from being replayed to a different client on a future cache hit.

```php
Configuration::buildRule([
    'handler' => [
        'type' => 'default_proxy',
        'host' => 'http://api:80',
        'cache' => './cache/api',
        'additional_excluded_headers' => ['X-Internal-Token']
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/persons', 'type' => 'exact']
    ]
]);
```

`additional_excluded_headers` is always merged on top of the resolved excluded-headers list (`excluded_headers ?? Tent\Content\ExcludedHeaderFilter::DEFAULT_EXCLUDED_HEADERS`). Passing `excluded_headers: []` explicitly disables all default protection — **this reintroduces the cross-client header replay risk the defaults exist to prevent**, so only do this if you have another way of keeping dangerous headers out of the response.

```php
Configuration::buildRule([
    'handler' => [
        'type' => 'default_proxy',
        'host' => 'http://api:80',
        'cache' => './cache/api',
        'mode' => 'allow',
        'allowed_headers' => ['Content-Type', 'Cache-Control']
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/persons', 'type' => 'exact']
    ]
]);
```

With `mode: 'allow'`, `allowed_headers` becomes the explicit, complete list of the only headers kept in cache storage — everything else is stripped. `allowed_headers` is required and must be non-empty in this mode; an empty/missing list throws `\InvalidArgumentException` (an empty allowlist would silently strip every header). Note that `skip_cache_header`/`require_cache_header` gate whether a response is cached **at all**, while `mode`/`excluded_headers`/`additional_excluded_headers`/`allowed_headers` instead control which individual headers are stripped from what gets stored once a response is being cached — the two option groups are independent and can be combined freely.

`Tent\Middlewares\CacheStalenessMiddleware`'s background-refresh writes reuse the header filter of `FileCacheMiddleware` automatically, so these options only need to be set on the handler (or on a manual `FileCacheMiddleware`). The same four options on `CacheStalenessMiddleware` are deprecated: ignored, with a warning logged. See [Middlewares](guides/tent/middlewares.md#cachestalenessmiddleware).

---

## ProxyRequestHandler (`proxy`)

`ProxyRequestHandler` is a lower-level proxy handler.

It only forwards the request as-is (plus any middlewares you explicitly configure). It does **not** add default header/caching middlewares automatically.

Use this handler when you want custom behavior that differs from `default_proxy`.

### Options

| Option | Type | Required | Default | Description |
|---|---|---|---|---|
| `host` | `string` | Yes (practical) | `''` | Backend host used for proxying |
| `connect_timeout` | `int` (seconds) | No | `5` | Maximum time to establish the connection to the backend (`CURLOPT_CONNECTTIMEOUT`). Must be a non-negative integer (otherwise `\InvalidArgumentException`); `0` disables the timeout |
| `timeout` | `int` (seconds) | No | `30` | Maximum total time for the whole upstream request (`CURLOPT_TIMEOUT`). Must be a non-negative integer (otherwise `\InvalidArgumentException`); `0` disables the timeout |

### Example: Fully custom proxy stack

```php
Configuration::buildRule([
    'handler' => [
        'type' => 'proxy',
        'host' => 'http://api:80'
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/persons', 'type' => 'exact']
    ],
    'middlewares' => [
        [
            'class' => 'Tent\\Middlewares\\RenameHeaderMiddleware',
            'from' => 'Host',
            'to' => 'X-Forwarded-Host'
        ],
        [
            'class' => 'Tent\\Middlewares\\SetHeadersMiddleware',
            'headers' => ['Host' => 'api.internal']
        ],
        [
            'class' => 'Tent\\Middlewares\\FileCacheMiddleware',
            'location' => './cache',
            'matchers' => [
                [
                    'class' => 'Tent\\Matchers\\StatusCodeMatcher',
                    'httpCodes' => ['2xx']
                ]
            ]
        ]
    ]
]);
```

### Example: Proxy to frontend dev server (Vite/HMR)

```php
Configuration::buildRule([
    'handler' => [
        'type' => 'proxy',
        'host' => 'http://frontend:8080'
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/', 'type' => 'exact'],
        ['method' => 'GET', 'uri' => '/assets/js/', 'type' => 'begins_with'],
        ['method' => 'GET', 'uri' => '/assets/css/', 'type' => 'begins_with'],
        ['method' => 'GET', 'uri' => '/@vite/', 'type' => 'begins_with'],
        ['method' => 'GET', 'uri' => '/node_modules/', 'type' => 'begins_with'],
        ['method' => 'GET', 'uri' => '/@react-refresh', 'type' => 'exact']
    ]
]);
```

---

## Upstream failures and timeouts

Both `proxy` and `default_proxy` accept `connect_timeout` (default `5` seconds) and `timeout` (default `30` seconds). They configure the default cURL client only; an injected `httpClient` is still wrapped by the failure handling below, but is responsible for its own timeouts.

These options and the failure handling below cover the handler's own upstream requests, not the refresh of [`CacheStalenessMiddleware`](guides/tent/middlewares.md#limitations-of-the-refresh), which keeps the stale entry when it [fails](guides/tent/middlewares.md#failed-refreshes).

When the backend cannot be reached or does not answer in time, Tent no longer returns an empty `200`:

- Transport failure (connection refused, DNS failure, reset, or no HTTP status at all) → `502 Bad Gateway`
- Timeout (connect or total) → `504 Gateway Timeout`

The response has an empty body and no upstream headers. The synthesized status goes through the rule's response middlewares like any other response, so a `StatusCodeMatcher` with `5xx` matches it. It is not cached under the default `cacheCodes` (`['2xx']`). Each failure logs a warn-level line with the method, the upstream URL without its query string, the cURL errno and the cURL error message.

```php
Configuration::buildRule([
    'handler' => [
        'type' => 'default_proxy',
        'host' => 'http://api:80',
        'connect_timeout' => 2,
        'timeout' => 10
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/persons', 'type' => 'exact']
    ]
]);
```

---

## StaticFileHandler (`static`)

`StaticFileHandler` serves files from a folder location.

It validates paths and returns:

- `403 Forbidden` for invalid paths
- `404 Not Found` for missing files

### Options

| Option | Type | Required | Default | Description |
|---|---|---|---|---|
| `location` | `string` | Yes | `''` | Base folder for static files |
| `conditional` | `bool` | No | `false` | Emit `ETag` / `Last-Modified` and answer conditional `GET` requests with `304 Not Modified` |

### Example: Serve static frontend files

```php
Configuration::buildRule([
    'handler' => [
        'type' => 'static',
        'location' => '/var/www/html/static/'
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/', 'type' => 'exact']
    ],
    'middlewares' => [
        [
            'class' => 'Tent\\Middlewares\\SetPathMiddleware',
            'path' => '/index.html'
        ]
    ]
]);
```

### Example: Serve static files from an assets folder

```php
Configuration::buildRule([
    'handler' => [
        'type' => 'static',
        'location' => '/var/www/html/static'
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/assets', 'type' => 'begins_with']
    ]
]);
```

### Conditional requests

With `'conditional' => true` (off by default), `GET` requests to the `static` handler get cheap revalidation:

- `200` responses also carry `ETag` (a quoted hash of the file size and mtime) and `Last-Modified` (the file mtime, IMF-fixdate).
- If `If-None-Match` matches the current ETag (`*`, comma-separated lists, and weak `W/` comparison are supported), Tent answers `304 Not Modified`.
- Otherwise, if `If-None-Match` is absent and `If-Modified-Since` is at or after the file mtime, Tent answers `304 Not Modified`. Unparseable dates are ignored.
- A `304` has an empty body and only the `ETag` / `Last-Modified` headers (no `Content-Type` / `Content-Length`). The file contents are not read.
- `403` / `404` responses are unchanged, and `HEAD` and other methods behave exactly as without the option.
- The rule's middlewares still run on the `304` response.

Because files are validated by size and mtime, a file replaced in place (same path) is served fresh on the next request.

### Example: Revalidate photos on every view

```php
Configuration::buildRule([
    'handler' => [
        'type' => 'static',
        'location' => '/var/www/html/photos',
        'conditional' => true
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/photos', 'type' => 'begins_with']
    ],
    'middlewares' => [
        ['class' => 'App\\Middlewares\\NoCacheMiddleware']
    ]
]);
```

To make clients revalidate on every view, pair the option with a `Cache-Control: no-cache` response header. `SetHeadersMiddleware` sets **request** headers, so the response header must come from a middleware that implements `processResponse`, for example:

```php
namespace App\Middlewares;

use Tent\Middlewares\Middleware;
use Tent\Models\Response;

class NoCacheMiddleware extends Middleware
{
    public static function build(array $attributes): self
    {
        return new self();
    }

    public function processResponse(Response $response): Response
    {
        $response->setHeaders(array_merge($response->headers(), ['Cache-Control: no-cache']));
        return $response;
    }
}
```

The middleware runs on both the `200` and the `304`, so unchanged files cost only a `304` round-trip.

---

## Using `class` Instead of `type`

You can define the handler explicitly with a class name:

```php
use Tent\RequestHandlers\DefaultProxyRequestHandler;

Configuration::buildRule([
    'handler' => [
        'class' => DefaultProxyRequestHandler::class,
        'host' => 'http://api:80',
        'cache' => false
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/persons', 'type' => 'exact']
    ]
]);
```

This is useful when you want to be explicit or when using custom handler classes.

---

## Middleware Order

For all handlers, middlewares listed in rule configuration are applied in order.

With `default_proxy`, there is an extra detail:

1. Internal default middlewares are created first (inside the handler constructor)
2. Rule-level middlewares are appended afterward

So rule-level middlewares run **after** the built-in default middlewares.

`prependMiddlewares` entries are inserted *before* the internal default middlewares (step 1), while `middlewares` entries are still appended after them (step 2) — so the full order is: `prependMiddlewares` → internal defaults → `middlewares`.

---

## Output

A custom handler must send every byte through the `Response` it returns. Tent sends that response once, after the handler and the middlewares have run.

```php
return new Response([
    'body' => 'Hello',
    'httpCode' => 200,
    'headers' => ['Content-Type: text/plain']
]);
```

- Anything printed directly (`echo`, `var_dump()`, or a byte order mark or blank line before `<?php` in a configuration or extension file) is discarded, unless `TENT_OUTPUT_GUARD=off`.
- PHP warnings, notices and deprecations are not printed: unless `TENT_OUTPUT_GUARD=off`, Tent turns `display_errors` off, so they go to the error log.
- To find the culprit of stray output, set `TENT_OUTPUT_GUARD=log`: it logs how many bytes were dropped and an excerpt, which may contain sensitive data.
- Calling `header()` directly, or writing or streaming straight to the output (`readfile()`, `php://output`, `flush()`), is unsupported.
- Do not end the request with `exit` or `die`, and catch the exceptions you want to answer yourself. Unless `TENT_OUTPUT_GUARD=off`, an escaping exception, fatal error or `exit` makes Tent answer `500 Internal Server Error` with `Cache-Control: no-store`, without the error message, provided the headers were not sent yet.

See [Stray output](guides/tent/reference/stray-output.md#stray-output) and [Failed requests](guides/tent/reference/stray-output.md#failed-requests) in the reference.

---

## MissingRequestHandler (404 Fallback)

`MissingRequestHandler` is used internally when no rule matches the request.

It always returns a `404 Not Found` response.

You usually do not configure it directly in rules.
