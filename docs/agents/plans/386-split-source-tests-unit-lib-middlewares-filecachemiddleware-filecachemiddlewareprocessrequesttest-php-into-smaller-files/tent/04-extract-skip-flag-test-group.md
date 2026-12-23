# Extract Skip Flag test group

Create `FileCacheMiddlewareProcessRequestSkipFlagTest.php` in the same `FileCacheMiddleware/` folder, namespace `Tent\Tests\Middlewares\FileCacheMiddleware`. Move the cache-skip-flag scenarios out of `FileCacheMiddlewareProcessRequestTest.php` verbatim: `testProcessRequestSkipsReadWhenCacheSkippedFlagIsSet`, `testProcessRequestSkipsReadWhenFlagSetAndMatchersWouldPass`, `testProcessRequestDoesNotEvictWhenCacheSkippedFlagIsSet`. Copy the shared `setUp()`/`tearDown()` fixture, the `use` statements these methods need, and the private helpers they call: `buildRequest()`, `buildMiddleware()`, `buildCache()`, and `buildCacheWithCode()`. Leave the originals in place in `FileCacheMiddlewareProcessRequestTest.php` for now (removed in step 05).

## Files to Change

- `source/tests/unit/lib/middlewares/FileCacheMiddleware/FileCacheMiddlewareProcessRequestSkipFlagTest.php` — new file holding the 3 Skip Flag test methods, fixture, `buildRequest`/`buildMiddleware`/`buildCache`/`buildCacheWithCode` helpers, and required `use` statements
