# Cache Configuration

How to configure tent's response cache, split by topic.

- [Enabling and disabling the cache](cache-configuration/enabling.md) — the `default_proxy` cache defaults, turning it off with `cache => false`, and choosing a `cache` directory and `cacheCodes`.
- [Bypassing the cache](cache-configuration/bypassing.md) — the `skip_cache_header` handler option and the proxy-internal `skipCache()` flag, including why the guard belongs in `prependMiddlewares` and the load-amplification warning.
- [Cache path safety and length](cache-configuration/path-limits.md) — the requests never cached because their path is unsafe or too long for the filesystem, the `warn` lines logged for each, and the cache directory's trust boundary.
- [What gets stored in cache](cache-configuration/stored-responses.md) — `require_cache_header` gating the write, the headers never written to cache, `additional_excluded_headers`, allow mode, and how the filter is shared with `CacheStalenessMiddleware`.
- [Manual `FileCacheMiddleware` setup](cache-configuration/manual-setup.md) — configuring `FileCacheMiddleware` explicitly on a `proxy` handler, and ordering the middlewares a cache hit would otherwise skip.
- [Custom cache hash generator](cache-configuration/request-hashing.md) — the default query-string hasher and the `request_hasher` option for keying cache entries on other request data.

[← Back to How to Use darthjee/tent](README.md)
