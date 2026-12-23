# Extract Basics test group

Create `FileCacheMiddlewareProcessRequestBasicsTest.php` in the same `FileCacheMiddleware/` folder, namespace `Tent\Tests\Middlewares\FileCacheMiddleware`. Move the basic cache-hit/cache-miss and logging scenarios out of `FileCacheMiddlewareProcessRequestTest.php` verbatim (no logic/assertion changes): `testProcessRequestReturnsCachedResponseWhenExists`, `testProcessRequestReturnsRequestWhenCacheDoesNotExist`, `testProcessRequestReturnsRequestWhenMethodDoesNotMatch`, `testProcessRequestReturnsRequestWithCustomRequestMethod`, `testLogsDebugWhenServingCached404`, `testLogsDebugForAllCachedStatuses`. Copy the shared `setUp()`/`tearDown()` fixture, the `use` statements these methods need, and the private helpers they call: `buildRequest()`, `buildMiddleware()`, `buildCache()`. Leave the originals in place in `FileCacheMiddlewareProcessRequestTest.php` for now (removed in step 05) so the suite stays green between steps.

## Files to Change

- `source/tests/unit/lib/middlewares/FileCacheMiddleware/FileCacheMiddlewareProcessRequestBasicsTest.php` — new file holding the 6 Basics test methods, fixture, `buildRequest`/`buildMiddleware`/`buildCache` helpers, and required `use` statements
