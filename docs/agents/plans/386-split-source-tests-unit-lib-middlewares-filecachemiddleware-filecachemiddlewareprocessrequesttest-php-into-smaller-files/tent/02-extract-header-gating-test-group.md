# Extract Header Gating test group

Create `FileCacheMiddlewareProcessRequestHeaderGatingTest.php` in the same `FileCacheMiddleware/` folder, namespace `Tent\Tests\Middlewares\FileCacheMiddleware`. Move the `skip_cache_header`/`require_cache_header` gating-on-read scenarios out of `FileCacheMiddlewareProcessRequestTest.php` verbatim: `testProcessRequestWithSkipCacheHeaderConfiguredAndMissingKeepsCurrentBehavior`, `testProcessRequestSkipsCacheReadWhenSkipCacheHeaderIsPresent`, `testProcessRequestSkipsCacheReadCaseInsensitively`, `testProcessRequestWithRequireCacheHeaderConfiguredHasNoEffectOnCacheRead`. Copy the shared `setUp()`/`tearDown()` fixture, the `use` statements these methods need, and the private helpers they call: `buildRequest()`, `buildMiddleware()`, `buildCache()`. Leave the originals in place in `FileCacheMiddlewareProcessRequestTest.php` for now (removed in step 05).

## Files to Change

- `source/tests/unit/lib/middlewares/FileCacheMiddleware/FileCacheMiddlewareProcessRequestHeaderGatingTest.php` — new file holding the 4 Header Gating test methods, fixture, `buildRequest`/`buildMiddleware`/`buildCache` helpers, and required `use` statements
