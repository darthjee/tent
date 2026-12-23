# Create FileCacheMiddlewareProcessResponseSkipFlagTest.php

Create `FileCacheMiddlewareProcessResponseSkipFlagTest.php` in the same folder, same namespace. Move the 5 `ProcessingRequest` cache-skip-flag test methods into it verbatim, including the one whose name doesn't literally contain "CacheSkippedFlag" but belongs to this block (`testProcessResponseStoresNothingWithRequireCacheHeaderWhenFlagIsSet`), plus the private helpers they call (`buildResponse`, `buildRequest`, `buildMiddleware`, `buildEvictingMiddleware`) and shared setup. Do not change any test logic, assertion, or data provider.

## Files to Change

- `source/tests/unit/lib/middlewares/FileCacheMiddleware/FileCacheMiddlewareProcessResponseSkipFlagTest.php` — new file containing `testProcessResponseDoesNotStoreWhenCacheSkippedFlagIsSet`, `testProcessResponseKeepsExistingEntryWhenCacheSkippedFlagIsSet`, `testProcessResponseStoresNothingWithRequireCacheHeaderWhenFlagIsSet`, `testProcessResponseDoesNotEvictWhenCacheSkippedFlagIsSet`, `testProcessResponseWithBareRequestFallbackBehavesAsBefore`, plus `buildResponse`/`buildRequest`/`buildMiddleware`/`buildEvictingMiddleware` and shared setup.
