# `FileCacheMiddleware`

Caches upstream responses to disk and serves them on subsequent identical requests, bypassing the backend entirely.

```php
[
    'class' => 'Tent\Middlewares\FileCacheMiddleware',
    'location' => './cache',
    'matchers' => [
        [
            'class' => 'Tent\Matchers\StatusCodeMatcher',
            'httpCodes' => ['2xx']
        ]
    ]
]
```

## Cache matchers

Matchers inside `FileCacheMiddleware` control which responses are stored. **All** matchers must pass for a response to be cached (logical AND).

**`StatusCodeMatcher`** — match by HTTP status code:

```php
// Cache exact codes
['class' => 'Tent\Matchers\StatusCodeMatcher', 'httpCodes' => [200, 301]]

// Cache any 2xx response
['class' => 'Tent\Matchers\StatusCodeMatcher', 'httpCodes' => ['2xx']]

// Cache 2xx and redirects
['class' => 'Tent\Matchers\StatusCodeMatcher', 'httpCodes' => ['2xx', 301, 302]]
```

**`RequestMethodMatcher`** — match by HTTP method:

```php
// Only cache GET and HEAD requests
['class' => 'Tent\Matchers\RequestMethodMatcher', 'requestMethods' => ['GET', 'HEAD']]
```

## Evicting error responses (`evictOn`)

`FileCacheMiddleware` accepts an optional `evictOn` (or `evict_on`) list of status codes or wildcard patterns. It is **disabled by default** (`[]`).

```php
[
    'class' => 'Tent\Middlewares\FileCacheMiddleware',
    'location' => './cache',
    'evictOn' => ['4xx', 500]
]
```

- On read, a cached entry whose stored status matches is removed and treated as a cache miss, so the request goes upstream.
- On write, a response whose status matches is not stored, and any existing entry for the same key is removed.
- Invalid values (a non-array, or entries that are neither an integer nor a pattern such as `4xx`) throw `\InvalidArgumentException` when the middleware is built.

## Cache file structure

Cache files are named from a hash of the request path. Each unique URI maps to a unique cache file. The `location` directory is created automatically if it does not exist.

> **Note**: There is no built-in cache expiry (see [`CacheStalenessMiddleware`](cache-staleness.md#cachestalenessmiddleware) to refresh old entries). To clear the cache, delete the files in the `location` directory.

### The `.tent-trash` folder

`CacheCleanupMiddleware` creates a `.tent-trash/` folder inside `location`, where cache directories are moved before being deleted. It is permanent, so tools listing or backing up the cache volume will see it. It is safe to delete when it is empty: it is recreated on demand. Leftovers from interrupted deletions are swept automatically once they are older than 10 minutes, at most one per cleanup target, by later cleanups. It must be a real directory: if a link or a file takes its place, a warning is logged and cache directories are deleted in place.

Its name is reserved: a request whose path resolves to `/.tent-trash` or anything under it (in any letter case) is proxied normally, but never cached. Deeper occurrences, such as `/users/.tent-trash`, are cached as usual.

[← Back to Middlewares](../middlewares.md)
