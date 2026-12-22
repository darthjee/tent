# Built-in Middlewares

## `SetHeadersMiddleware`

Sets or overrides request headers before the request is forwarded.

```php
[
    'class' => 'Tent\\Middlewares\\SetHeadersMiddleware',
    'headers' => [
        'Host' => 'backend.local',
        'X-Custom-Header' => 'value'
    ]
]
```

**When to use**: When the backend service expects a specific `Host` header, or when you need to inject custom headers for authentication or routing.

## `RenameHeaderMiddleware`

Renames a request header by copying its value to a new header name and removing the original.

```php
[
    'class' => 'Tent\\Middlewares\\RenameHeaderMiddleware',
    'from'  => 'Host',
    'to'    => 'X-Original-Host'
]
```

**When to use**: When you need to preserve the original value of a header under a different name before overriding it (e.g., saving the original `Host` as `X-Original-Host`).

## `SetPathMiddleware`

Rewrites the request path before it is processed by the handler.

```php
[
    'class' => 'Tent\\Middlewares\\SetPathMiddleware',
    'path' => '/index.html'
]
```

**When to use**: When serving static files with `StaticFileHandler` and you want all requests to a route to resolve to a specific file (e.g., single-page applications where `/` maps to `/index.html`).

## `FileCacheMiddleware`

Caches responses to disk and serves them on subsequent requests. Caching behaviour is controlled by matchers.

```php
[
    'class' => 'Tent\\Middlewares\\FileCacheMiddleware',
    'location' => './cache',
    'matchers' => [
        [
            'class' => 'Tent\\Matchers\\StatusCodeMatcher',
            'httpCodes' => [200]
        ]
    ]
]
```

**When to use**: When proxying expensive or slow backend calls and you want to cache successful responses to reduce load and improve response times.

- `location` and `matchers` control *where* and *whether* a response is cached.
- `request_hasher` (optional) controls *how the cache key is derived* — a `RequestHasher` configuration (`class` key), following the same strategy pattern as matchers. Defaults to `Tent\Cache\QueryRequestHasher` (hash of the query string) when omitted. See [Creating Request Hashers](../guides/tent/creating-request-hashers.md) for writing a custom one.

- A request can be excluded from caching entirely, either by the `skip_cache_header` handler option (driven by a client header) or by a middleware calling `$request->skipCache()` (proxy-internal, never a header). See [Bypass cache from a middleware](../guides/tent/cache-configuration/bypassing.md#bypass-cache-from-a-middleware).

See [FileCacheMiddleware Matchers](../file-cache-middleware-matchers.md) for detailed matcher configuration.

## `CacheCleanupMiddleware`

Deletes stale `FileCacheMiddleware` cache directories on mutating requests (`POST`, `PATCH`, `PUT`, `DELETE`), before the request is forwarded upstream.

```php
[
    'class'    => 'Tent\\Middlewares\\CacheCleanupMiddleware',
    'location' => './cache',
    'clear'    => ['collection', 'entity'],
    'custom'   => [
        '/games/:game_slug/photo_upload' => [
            '/games.json',
            '/games/:game_slug.json',
        ]
    ]
]
```

- `location` must match the `location` used by the corresponding `FileCacheMiddleware`.
- `clear` (optional) selects which cache directories to delete: `collection` (the parent-resource cache dir) and/or `entity` (the specific resource's cache dir). Defaults to `['collection']` on `POST`, and `['collection', 'entity']` on `PATCH`/`PUT`/`DELETE`.
- `custom` (optional) maps a `:placeholder` route pattern to an explicit list of cache path templates to clear when a mutating request matches it. On a match, the captured placeholder values are substituted into every target template (e.g. the actual `game_slug` value fills in `:game_slug` in `/games/:game_slug.json`) before that concrete path's cache is cleared. More than one `custom` pattern may match the same request, and all matches apply. `custom` is additive — it never replaces `clear`'s `collection`/`entity` cleanup; both run for a matching mutating request.
  - Supported placeholders (by name, matched exactly or by suffix):
    - `:slug` or `:<anything>_slug` — letters, digits, dashes, underscores (`[A-Za-z0-9_-]+`).
    - `:id` or `:<anything>_id` — digits only (`[0-9]+`).
    - `:uuid` or `:<anything>_uuid` — canonical UUID shape (`[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}`).
  - Any other placeholder name is a configuration error.

**When to use**: Whenever `FileCacheMiddleware` caches `GET` responses for a resource that can also be written to — keeps cached collection/entity responses from going stale after a write. Use `custom` for routes that don't fit the `collection`/`entity` segment-count model, such as an action nested under an entity (e.g. `/games/:game_slug/photo_upload`) or a non-numeric entity segment.

## `CacheStalenessMiddleware`

Stale-while-revalidate for `FileCacheMiddleware`: a cached response older than `maxAgeSeconds` is still served as it is, and its entry is refreshed from the upstream for later requests.

```php
[
    'class' => 'Tent\\Middlewares\\CacheStalenessMiddleware',
    'location' => './cache',
    'host' => 'http://api:80',
    'maxAgeSeconds' => 300
]
```

- `location` (required) should match the `location` used by the corresponding `FileCacheMiddleware`. The entry checked and refreshed is always the one which was served.
- `host` (required) is the upstream base URL to re-contact when refreshing (e.g. the same `host` configured on the rule's `proxy`/`default_proxy` handler).
- `maxAgeSeconds` (or `max_age_seconds`) is the age, in seconds, past which a cached entry is considered stale. It defaults to `0`, so always set it.
- `evictOn` (or `evict_on`) optionally lists the status codes that remove the entry when a refresh receives them.
- A [failed refresh](../guides/tent/middlewares/cache-staleness.md#failed-refreshes) (a transport error, including an interrupted or partial transfer, or an exception from the upstream request) keeps the stale entry untouched, whatever its status code, and logs a warning.
- It acts in the response phase, and only on responses served from cache by `FileCacheMiddleware`: a response set by another middleware, a custom one included, never triggers a refresh. Configuring it **after** `FileCacheMiddleware` is recommended, although any position in the same handler works.
- The refresh write uses the header filter of that `FileCacheMiddleware`. The `mode`, `excluded_headers`, `additional_excluded_headers` and `allowed_headers` options of this middleware are **deprecated**: ignored, with a warning logged, and to be removed in the next major version.
- A sentinel file (`<meta-file>.refreshing`) debounces concurrent stale requests for the same entry while its refresh is in flight. A sentinel older than `sentinel_ttl_seconds` (e.g. left behind by a refresh that crashed) is taken over by the next stale hit, which refreshes the entry and logs a warning. The debounce is best effort, not a lock: the same entry may be refreshed more than once at a time.
- `sentinel_ttl_seconds` (or `sentinelTtlSeconds`, snake_case wins) is optional: an integer number of seconds, defaulting to `60` and not tied to `maxAgeSeconds`. With `0` or a negative value the sentinel never expires, which was the behaviour before this option existed. See [`CacheStalenessMiddleware`](../guides/tent/middlewares/cache-staleness.md#cachestalenessmiddleware) for details.
- The refresh is a direct request to `host`, not a new pass through the rule: see [the limitations of the refresh](../guides/tent/middlewares/cache-staleness.md#limitations-of-the-refresh) before enabling it.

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
            'class' => 'Tent\\Middlewares\\FileCacheMiddleware',
            'location' => './cache'
        ],
        [
            'class' => 'Tent\\Middlewares\\CacheStalenessMiddleware',
            'location' => './cache',
            'host' => 'http://api:80',
            'maxAgeSeconds' => 300
        ]
    ]
]);
```

**When to use**: When serving slightly outdated content is acceptable, and cache entries should be renewed as they are requested.

**Caveat — "background" is FPM-dependent**: Tent has no real async/job-queue infrastructure. The refresh is deferred via `fastcgi_finish_request()` + `register_shutdown_function()` when running under PHP-FPM, so the client gets the stale response immediately and the refresh happens afterwards in the same PHP process. When `fastcgi_finish_request()` is not available (mod_php, CLI, built-in server), the refresh runs synchronously, before the response is sent. **This is the case of the shipped `php:8.4-apache` (mod_php) image**: there, a request hitting a stale entry waits for a full upstream round trip.

[← Back to Creating Middlewares](../creating-middlewares.md)
