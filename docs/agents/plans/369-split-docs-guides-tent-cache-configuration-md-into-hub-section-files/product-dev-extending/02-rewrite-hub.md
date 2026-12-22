# Rewrite the hub

Replace the body of `docs/guides/tent/cache-configuration.md` with a hub: the `# Cache Configuration` title, a new one-line intro, one bullet per section file, and the existing back-link to the guide README. Nothing of the body stays — the original file has no intro text before `## Cache enabled (default)`, so the intro line is written fresh, as #363 did for `reference.md`.

Follow the shape of `docs/guides/tent/middlewares.md` and `docs/guides/tent/reference.md`: each bullet is a link to the section file followed by an em dash and a short description of what that section covers, so the hub works as a table of contents.

Bullets, in the order the sections appeared in the original file:

- `enabling.md` — the `default_proxy` cache defaults, turning it off with `cache => false`, and choosing a `cache` directory and `cacheCodes`.
- `bypassing.md` — the `skip_cache_header` handler option and the proxy-internal `skipCache()` flag, including why the guard belongs in `prependMiddlewares` and the load-amplification warning.
- `path-limits.md` — the requests never cached because their path is unsafe or too long for the filesystem, the `warn` lines logged for each, and the cache directory's trust boundary.
- `stored-responses.md` — `require_cache_header` gating the write, the headers never written to cache, `additional_excluded_headers`, allow mode, and how the filter is shared with `CacheStalenessMiddleware`.
- `manual-setup.md` — configuring `FileCacheMiddleware` explicitly on a `proxy` handler, and ordering the middlewares a cache hit would otherwise skip.
- `request-hashing.md` — the default query-string hasher and the `request_hasher` option for keying cache entries on other request data.

The file ends with the unchanged `[← Back to How to Use darthjee/tent](README.md)`.

## Files to Change

- `docs/guides/tent/cache-configuration.md` — body replaced by the hub; title and back-link kept, 310 lines down to roughly 15.
