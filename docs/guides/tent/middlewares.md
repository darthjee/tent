# Middlewares

Middlewares sit between the incoming request and the handler. Each middleware can:

- **Modify the request** before it reaches the handler (change headers, rewrite paths, serve from cache).
- **Modify the response** before it is sent to the client (add headers, cache to disk).

Middlewares are applied in the order they appear in the configuration array.

- [`FileCacheMiddleware`](middlewares/file-cache.md) — caches upstream responses to disk; cache matchers, evicting error responses (`evictOn`), the cache file structure and the `.tent-trash` folder.
- [`CacheStalenessMiddleware`](middlewares/cache-staleness.md) — serves a stale cache entry as it is and refreshes it for later requests; options, when a refresh happens, failed refreshes, header filtering and the limitations of the refresh.
- [`CacheCleanupMiddleware`](middlewares/cache-cleanup.md) — deletes stale cache directories when a mutating request arrives; `clear` targets, `custom` route patterns and path safety.
- [`FilterQueryParamsMiddleware`](middlewares/filter-query-params.md) — filters the request's query string against an allow/deny list before it reaches the handler, so the cache key reflects it.
- [Header and path middlewares](middlewares/misc-middlewares.md) — `SetHeadersMiddleware`, `RenameHeaderMiddleware`, `SetPathMiddleware` and `RedirectMiddleware`.

[← Back to How to Use darthjee/tent](README.md)
