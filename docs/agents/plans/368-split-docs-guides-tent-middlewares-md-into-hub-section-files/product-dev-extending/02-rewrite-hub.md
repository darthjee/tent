# Rewrite the hub

Replace the body of `docs/guides/tent/middlewares.md` with a short hub: the existing intro paragraph, a link list to the five new section files, and the existing document footer.

## Files to Change

- `docs/guides/tent/middlewares.md` — keep the `# Middlewares` title and the existing intro (what middlewares do, and that they apply in configuration order — original lines 3–8). Remove all 8 middleware sections (replaced by the link list below) and the final `---` content before them. Keep the trailing `[← Back to How to Use darthjee/tent](README.md)` footer at the end, unchanged (its target path, `docs/guides/tent/README.md`, is unaffected by this split since the hub stays at the same path).

  Link list (in the original sections' order):

  ```markdown
  - [FileCacheMiddleware](middlewares/file-cache.md) — caches upstream responses to disk, cache matchers, evicting error responses, and the `.tent-trash` folder.
  - [CacheStalenessMiddleware](middlewares/cache-staleness.md) — serves a stale cache entry while refreshing it in the background; options, when a refresh happens, failed refreshes, header filtering, and the refresh's limitations.
  - [CacheCleanupMiddleware](middlewares/cache-cleanup.md) — removes cache entries for a configured path.
  - [FilterQueryParamsMiddleware](middlewares/filter-query-params.md) — strips query parameters from the cache key before `FileCacheMiddleware` runs.
  - [Header and path middlewares](middlewares/misc-middlewares.md) — `SetHeadersMiddleware`, `RenameHeaderMiddleware`, `SetPathMiddleware`, `RedirectMiddleware`.
  ```

  Word the bullet descriptions from the actual section content if it reads better once written — these are a starting point, not a fixed script.
