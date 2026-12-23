# Create FileCacheMiddlewareProcessResponseEvictionTest.php

Create `FileCacheMiddlewareProcessResponseEvictionTest.php` in the same folder, same namespace. Move the 4 eviction-policy test methods into it verbatim, plus the private helpers they call (`buildResponse`, `buildRequest`, `buildEvictingMiddleware`) and shared setup. Do not change any test logic, assertion, or data provider.

## Files to Change

- `source/tests/unit/lib/middlewares/FileCacheMiddleware/FileCacheMiddlewareProcessResponseEvictionTest.php` — new file containing `testProcessResponseDoesNotStoreEvictedCode`, `testProcessResponseRemovesExistingEntryWhenCodeEvicted`, `testProcessResponseStoresNonEvictedCode`, `testProcessResponseStoresErrorWhenPolicyDisabled`, plus `buildResponse`/`buildRequest`/`buildEvictingMiddleware` and shared setup.
