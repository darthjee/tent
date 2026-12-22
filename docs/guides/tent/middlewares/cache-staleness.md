# `CacheStalenessMiddleware`

Stale-while-revalidate for `FileCacheMiddleware`: a cached response older than `maxAgeSeconds` is still served as it is, and its entry is refreshed from the upstream for later requests. Configure it **after** `FileCacheMiddleware`, with the same `location`.

> **The refresh is not in the background on the shipped image.** `php:8.4-apache` runs PHP as mod_php, which has no `fastcgi_finish_request()`, so the refresh runs synchronously, before the response is sent: a request hitting a stale entry waits for a full upstream round trip. Only where that function exists (PHP-FPM) is the refresh deferred until after the response.

On `default_proxy`, which already has a `FileCacheMiddleware` (`./cache` by default), only add this middleware:

```php
Configuration::buildRule([
    'handler' => [
        'type' => 'default_proxy',
        'host' => 'http://api:80'
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/api/', 'type' => 'begins_with']
    ],
    'middlewares' => [
        [
            'class' => 'Tent\Middlewares\CacheStalenessMiddleware',
            'location' => './cache',
            'host' => 'http://api:80',
            'maxAgeSeconds' => 300
        ]
    ]
]);
```

On `proxy`, configure both, listing the request middlewares the upstream needs first (see [Limitations](#limitations-of-the-refresh)):

```php
Configuration::buildRule([
    'handler' => [
        'type' => 'proxy',
        'host' => 'http://api:80'
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/api/', 'type' => 'begins_with']
    ],
    'middlewares' => [
        [
            'class' => 'Tent\Middlewares\SetHeadersMiddleware',
            'headers' => ['Host' => 'api']
        ],
        [
            'class' => 'Tent\Middlewares\FileCacheMiddleware',
            'location' => './cache',
            'matchers' => [
                ['class' => 'Tent\Matchers\StatusCodeMatcher', 'httpCodes' => ['2xx']]
            ],
            'evictOn' => ['4xx']
        ],
        [
            'class' => 'Tent\Middlewares\CacheStalenessMiddleware',
            'location' => './cache',
            'host' => 'http://api:80',
            'maxAgeSeconds' => 300,
            'evictOn' => ['4xx']
        ]
    ]
]);
```

## Options

- **`location`** (required) — use the same value as `FileCacheMiddleware`. It does not select the entry: the one checked and refreshed is always the one which was served.
- **`host`** (required) — base URL of the upstream the refresh is sent to, usually the handler's `host`.
- **`maxAgeSeconds`** (or `max_age_seconds`) — age, in seconds, above which an entry is stale. Always set it: it defaults to `0`.
- **`evictOn`** (or `evict_on`, camelCase wins) — optional list of status codes or wildcard patterns. When a refresh receives a non-2xx response matching the list, the cache entry is removed instead of kept. Defaults to `[]` (disabled): non-2xx refresh responses keep the stale entry. A [failed refresh](#failed-refreshes), such as an interrupted transfer, **never** evicts, whatever its status code. Invalid values throw `\InvalidArgumentException` when the middleware is built.
- **`sentinelTtlSeconds`** (or `sentinel_ttl_seconds`, snake_case wins) — age, in seconds, after which the sentinel of a refresh is [considered abandoned](#when-a-refresh-happens) and taken over. Defaults to `60`, twice the 30 seconds total timeout of a refresh, and is not related to `maxAgeSeconds`. Pass a plain integer number of seconds: the value goes through PHP's integer cast and never throws, so a string with no leading number (e.g. `'abc'`) becomes `0`, one with a leading number keeps it (`'5m'` means 5 seconds) and fractions are truncated (`0.5` becomes `0`). An explicit value which is, or is cast to, `0` or less means the sentinel never expires.

> **Behaviour change:** abandoned refresh sentinels are now taken over after 60s (logged at `warn`); set `sentinel_ttl_seconds: 0` to restore the previous never-expire behaviour.

> **Behaviour change:** the `warn` line logged on a takeover was [reworded](#when-a-refresh-happens) (its `[stale] - ` prefix and its fields are unchanged); update anything matching its exact text.

Use the same `evictOn` list on both `FileCacheMiddleware` and `CacheStalenessMiddleware` for a given `location`, so the read/write policy and the refresh policy stay consistent.

## When a refresh happens

- The check runs in the response phase (`processResponse()`) and only acts on responses `FileCacheMiddleware` served from cache. A cache miss, an entry evicted on read, a request flagged with [`skipCache()`](../cache-configuration/bypassing.md#bypass-cache-from-a-middleware) or a response set by any other middleware (custom ones included) never triggers a refresh.
- The response being sent is never modified.
- Every middleware of the handler runs in the response phase, so it also works when listed before `FileCacheMiddleware` or in `prependMiddlewares`. Listing it after, with the same `location`, is recommended for readability.
- While a refresh is in flight, a sentinel file (`<meta-file>.refreshing`) keeps other stale hits on the same entry from starting another one (best effort). It holds the time it was written. When a refresh finishes, the sentinel is removed only if it still holds the time written by that refresh: one taken over by a later refresh is left to its new owner, and one which cannot be read, or which the refresh failed to write, is left in place too.
- A sentinel older than [`sentinelTtlSeconds`](#options) is expired: its refresh may have crashed, or just be slower than the TTL. The next stale hit on its entry takes it over (overwrites it and refreshes the entry). Its age is counted from the time it holds, or from its modification time when it holds no valid one. A `warn` line is logged:

  ```text
  [stale] - refresh sentinel expired (refresh crashed or slower than TTL), taking over — uri: <request path>, age: <seconds>, sentinelTtlSeconds: <ttl>
  ```

- A refresh which finds, when it finishes, that its sentinel was taken over leaves it in place and logs a `warn` line:

  ```text
  [stale] - refresh outlived its sentinel, which was taken over; leaving it in place — uri: <request path>, elapsed: <seconds>, sentinelTtlSeconds: <ttl>
  ```

  It means [`sentinelTtlSeconds`](#options) is lower than the real duration of a refresh: raise it above the logged `elapsed`.

- The sentinel is not a lock: simultaneous stale hits (two takeovers included), or a slow refresh outliving the TTL, can cause a duplicate refresh. Apart from simultaneous hits, a slow refresh causes at most one redundant refresh per TTL period.
- `FileCacheMiddleware` never writes a response back into the entry it was served from, so an entry evicted by a refresh stays evicted.

## Failed refreshes

A refresh fails when cURL reports a transport error (e.g. a connection failure, a timeout, or an interrupted or partial transfer) or when the upstream request raises an exception. The stale entry is then kept untouched: it is neither replaced, re-dated nor evicted, whatever status code was received and whatever `evictOn` lists. A `warn` line is logged, which for a transport error reads:

```text
[refresh] - background cache refresh failed — uri: <request path>, reason: upstream transport failure (cURL errno: <errno>), keeping stale cache
```

## Header filtering

The refresh stores headers through the filter of the `FileCacheMiddleware` which served the entry, so [header filtering](../cache-configuration/stored-responses.md#filter-headers-stored-in-cache) is configured there (or on the `default_proxy` handler) only.

The `mode`, `excluded_headers`, `additional_excluded_headers` and `allowed_headers` options of `CacheStalenessMiddleware` are **deprecated** and will be removed in the next major version. They are accepted but ignored, and no longer validated. When any of them is present, even with a `null` value, a `warn` line is logged each time the middleware is built, that is, on every request handled by the rule (`<keys>` lists the ones found, separated by commas):

```text
[deprecated] - CacheStalenessMiddleware ignores option(s): <keys> — the cache refresh uses the header filter of FileCacheMiddleware; they will be removed in the next major version
```

## Limitations of the refresh

The refresh is a direct request to `host`, replaying the request which hit the stale entry. It does not go through the rule again.

**What is sent**

- The client's headers are replayed. A `Range` header can bring back a partial `206`, which then replaces the full entry. Conditional headers (e.g. `If-None-Match`) can bring back a `304`, which is not stored.
- Request middlewares listed after `FileCacheMiddleware` do not run on a cache hit, so their changes (e.g. `Host`, authentication or path rewrites) are missing from the refresh. On `proxy`, list them before `FileCacheMiddleware`. On `default_proxy`, rule `middlewares` always come after the built-in cache, so use `prependMiddlewares`; a `Host` set there is overwritten by the built-in one (the handler's host), so a custom `Host` requires a `proxy` rule.
- A cached non-`GET` entry (e.g. `POST`) is sent upstream again, body included. `default_proxy` caches every method, so add this middleware only to rules matching `GET`, or restrict a manual `FileCacheMiddleware` with a `RequestMethodMatcher`.

**What is stored**

- Any `2xx` response of a refresh which did not [fail](#failed-refreshes) is stored: `FileCacheMiddleware`'s `matchers` (`cacheCodes` on `default_proxy`), `require_cache_header` and a `skip_cache_header` in the response are ignored.
- Neither the handler nor any `processResponse()` is applied before storing, so the processing of a custom handler (see [`class` override](https://github.com/darthjee/tent/blob/main/docs/request-handlers/custom-handlers.md#using-class-instead-of-type)) is lost on a refreshed entry. Response middlewares still run on every response served.
- A response with neither `Content-Length` nor chunked encoding ends when the upstream closes the connection. If it is closed cleanly before the body is complete, no transport error is reported, and a truncated `2xx` body replaces the entry.

**Timing**

- The handler's `connect_timeout` and `timeout` are ignored: the refresh waits up to 5 seconds to connect and 30 seconds in total.
- A refresh which neither stores nor evicts, a failed one included, leaves the entry's age unchanged, so the next stale hit tries again. While the upstream is down, stale hits therefore keep attempting refreshes and, on the shipped image, waiting for them.
- If PHP dies during a refresh (a fatal error, or the process being killed), its sentinel file is left behind. The entry recovers by itself: the first stale hit after [`sentinelTtlSeconds`](#options) takes the sentinel over and refreshes it. Only with a TTL `<= 0` is the entry not refreshed again until that file or the entry's directory is deleted.

[← Back to Middlewares](../middlewares.md)
