# Create FileCacheMiddlewareProcessResponseHeaderGatingTest.php

Create `FileCacheMiddlewareProcessResponseHeaderGatingTest.php` in the same folder, same namespace. Move the 11 `skip_cache_header`/`require_cache_header` gating test methods into it verbatim, including the two whose names don't literally contain "SkipCacheHeader"/"RequireCacheHeader" but belong to this block (`testProcessResponseSkipsCacheWriteCaseInsensitively`, `testProcessResponseSkipsCacheWriteWhenBothHeadersConfiguredAndBothPresentInResponse`), plus the private helpers they call (`buildResponse`, `buildRequest`, `buildMiddleware`) and shared setup. This is the largest resulting file (~280 lines) — keep it as-is for now, but flag in review if it grows past 300 lines later. Do not change any test logic, assertion, or data provider.

## Files to Change

- `source/tests/unit/lib/middlewares/FileCacheMiddleware/FileCacheMiddlewareProcessResponseHeaderGatingTest.php` — new file containing all 11 header-gating methods listed in [tent.md](../tent.md)'s Context table, plus `buildResponse`/`buildRequest`/`buildMiddleware` and shared setup.
