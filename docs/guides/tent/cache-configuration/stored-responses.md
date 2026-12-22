# What Gets Stored in Cache

## Require header before caching

When you only want to cache responses that opt in explicitly, configure `require_cache_header`. It is the write-only counterpart to `skip_cache_header`: it only checks the **response**, never the request, and gates the cache write — a response is only stored when the configured header is present in it:

```php
Configuration::buildRule([
    'handler' => [
        'type'                  => 'default_proxy',
        'host'                  => 'http://api:3000',
        'cache'                 => './cache/api',
        'require_cache_header'  => 'X-Cache-Allow'
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/api/', 'type' => 'begins_with']
    ]
]);
```

`skip_cache_header` and `require_cache_header` can be combined:

```php
'skip_cache_header'    => 'X-Skip-Cache',   // presence in request OR response → don't cache
'require_cache_header' => 'X-Cache-Allow',  // absence in response → don't cache (response-only)
```

If both are configured and both headers are found in the response, the response is **not** cached — `skip_cache_header` wins.

## Filter headers stored in cache

With zero configuration, a curated list of dangerous headers (`Set-Cookie`, `Set-Cookie2`, `WWW-Authenticate`, `Proxy-Authenticate`) is never written to cache. This stops a session cookie (or similar) received by one client from being replayed to a different client on a future cache hit.

To strip additional headers on top of the defaults, configure `additional_excluded_headers`:

```php
Configuration::buildRule([
    'handler' => [
        'type'                         => 'default_proxy',
        'host'                         => 'http://api:3000',
        'cache'                        => './cache/api',
        'additional_excluded_headers'  => ['X-Internal-Token']
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/api/', 'type' => 'begins_with']
    ]
]);
```

To keep only an explicit set of headers instead, switch to allow mode with `mode: 'allow'` and `allowed_headers`:

```php
Configuration::buildRule([
    'handler' => [
        'type'            => 'default_proxy',
        'host'            => 'http://api:3000',
        'cache'           => './cache/api',
        'mode'            => 'allow',
        'allowed_headers' => ['Content-Type', 'Cache-Control']
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/api/', 'type' => 'begins_with']
    ]
]);
```

`skip_cache_header`/`require_cache_header` decide **whether** a response is cached at all; `mode`/`excluded_headers`/`additional_excluded_headers`/`allowed_headers` decide which headers are stripped from what gets stored once a response is being cached — the two are independent and can be combined freely. See [Request Handlers](https://github.com/darthjee/tent/blob/main/docs/request-handlers/default-proxy.md#defaultproxyrequesthandler-default_proxy) for the full option table, including how `excluded_headers` fully overrides the default list and why an empty `allowed_headers` throws.

If you also use [`CacheStalenessMiddleware`](../middlewares/cache-staleness.md#cachestalenessmiddleware) for the same `location`, its background-refresh writes reuse `FileCacheMiddleware`'s header filter automatically; its own header-filter options are deprecated (ignored, with a warning logged). `evictOn` (or `evict_on`) is not shared: use matching lists on both middlewares so that entries evicted on read/write by `FileCacheMiddleware` and entries evicted when a background refresh receives a matching status code follow the same rule. It is disabled by default. A [failed refresh](../middlewares/cache-staleness.md#failed-refreshes) (a transport error, including an interrupted or partial transfer, or an exception from the upstream request) keeps the stale entry, whatever its status code. If the PHP process running a refresh dies, [`sentinel_ttl_seconds`](../middlewares/cache-staleness.md#cachestalenessmiddleware) (`60` by default) sets how long it takes before another refresh of that entry can be started.

[← Back to Cache Configuration](../cache-configuration.md)
