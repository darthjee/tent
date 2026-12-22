# DefaultProxyRequestHandler (`default_proxy`)

`DefaultProxyRequestHandler` is the recommended proxy handler.

It automatically adds:

1. `RenameHeaderMiddleware('Host', 'X-Forwarded-Host')`
2. `SetHeadersMiddleware(['Host' => <configured host>])`
3. `FilterQueryParamsMiddleware(...)` (only when `filter_query_params` is configured)
4. `FileCacheMiddleware(...)` (unless cache is disabled)

## Options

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

## Example: Default proxy with built-in cache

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

## Example: Disable cache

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

## Example: Custom cache location and status code match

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

## Example: Bypass cache with a request header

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

## Example: Require a header before caching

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

## Example: Combine skip and require cache headers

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

## Example: Filter query parameters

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

## Example: Exclude headers from cache storage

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

`Tent\Middlewares\CacheStalenessMiddleware`'s background-refresh writes reuse the header filter of `FileCacheMiddleware` automatically, so these options only need to be set on the handler (or on a manual `FileCacheMiddleware`). The same four options on `CacheStalenessMiddleware` are deprecated: ignored, with a warning logged. See [Middlewares](../guides/tent/middlewares/cache-staleness.md#cachestalenessmiddleware).

[← Back to Request Handlers](../request-handlers.md)
