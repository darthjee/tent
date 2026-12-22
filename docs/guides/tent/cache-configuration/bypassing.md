# Bypassing the Cache

## Bypass cache with request header

When you need to force fresh responses for specific calls, configure `skip_cache_header`. Any request containing this header skips cache reads and writes for that request lifecycle:

```php
Configuration::buildRule([
    'handler' => [
        'type'              => 'default_proxy',
        'host'              => 'http://api:3000',
        'cache'             => './cache/api',
        'skip_cache_header' => 'X-Skip-Cache'
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/api/', 'type' => 'begins_with']
    ]
]);
```

## Bypass cache from a middleware

A custom middleware can bypass the cache for a single request by calling `skipCache()` on the `ProcessingRequest`. The flag is proxy-internal: it is one-way (it cannot be cleared), it is never sent as a header to the upstream or the client, and it cannot be set from configuration.

```php
use Tent\Middlewares\Middleware;
use Tent\Models\ProcessingRequest;

class SkipCacheForAdminsMiddleware extends Middleware
{
    public static function build(array $attributes): self
    {
        return new self();
    }

    public function processRequest(ProcessingRequest $request): ProcessingRequest
    {
        if (str_starts_with($request->requestPath(), '/admin/')) {
            $request->skipCache();
        }

        return $request;
    }
}
```

Declare the guard in `prependMiddlewares` so it runs before the handler's built-in `FileCacheMiddleware`:

```php
Configuration::buildRule([
    'handler' => [
        'type'  => 'default_proxy',
        'host'  => 'http://api:3000',
        'cache' => './cache/api'
    ],
    'prependMiddlewares' => [
        ['class' => 'SkipCacheForAdminsMiddleware']
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/', 'type' => 'begins_with']
    ]
]);
```

When the flag is set, `FileCacheMiddleware` performs no cache read, no cache write and no `evictOn` eviction, and `CacheStalenessMiddleware` schedules no background refresh. `CacheCleanupMiddleware` ignores the flag.

**Placement matters.** A full bypass (no read and no write) works only from `prependMiddlewares`. If the guard is declared in `middlewares`, it runs after the built-in `FileCacheMiddleware`, which short-circuits the chain on a cache hit; in that position only the write of a cache miss is skipped on a `default_proxy` handler. On a hit the guard does not run, so a configured `CacheStalenessMiddleware` still refreshes a stale entry.

> **Warning**: every flagged request goes upstream. If your trigger is client-controllable, so is the bypass, and a client can use it to amplify load on your backend.

[← Back to Cache Configuration](../cache-configuration.md)
