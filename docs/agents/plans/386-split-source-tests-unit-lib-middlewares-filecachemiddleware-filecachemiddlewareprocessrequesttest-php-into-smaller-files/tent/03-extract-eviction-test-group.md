# Extract Eviction test group

Create `FileCacheMiddlewareProcessRequestEvictionTest.php` in the same `FileCacheMiddleware/` folder, namespace `Tent\Tests\Middlewares\FileCacheMiddleware`. Move the eviction-policy-on-read scenarios out of `FileCacheMiddlewareProcessRequestTest.php` verbatim: `testProcessRequestTreatsEvictedStoredCodeAsMiss`, `testProcessRequestRemovesEvictedEntryFiles`, `testProcessRequestServesNonMatchingCodeWithEvictOn`, `testProcessRequestServesStoredErrorByDefault`. Copy the shared `setUp()`/`tearDown()` fixture, the `use` statements these methods need, and the private helpers they call: `buildRequest()`, `buildMiddleware()`, `buildCache()` (used by `testProcessRequestServesNonMatchingCodeWithEvictOn`), and `buildCacheWithCode()` (used by the other three). Leave the originals in place in `FileCacheMiddlewareProcessRequestTest.php` for now (removed in step 05).

## Files to Change

- `source/tests/unit/lib/middlewares/FileCacheMiddleware/FileCacheMiddlewareProcessRequestEvictionTest.php` — new file holding the 4 Eviction test methods, fixture, `buildRequest`/`buildMiddleware`/`buildCache`/`buildCacheWithCode` helpers, and required `use` statements
