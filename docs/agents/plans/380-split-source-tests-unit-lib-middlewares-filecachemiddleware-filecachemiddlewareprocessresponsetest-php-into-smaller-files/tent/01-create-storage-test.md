# Create FileCacheMiddlewareProcessResponseStorageTest.php

Create `FileCacheMiddlewareProcessResponseStorageTest.php` in the same `FileCacheMiddleware/` folder, same namespace as the original file. Move the 5 basic store/overwrite/wildcard-code test methods into it verbatim, plus the private helper methods they call (`buildResponse`, `buildRequest`, `buildMiddleware`) and the `setUp()`/properties the original class declares. Do not change any test logic, assertion, or data provider.

## Files to Change

- `source/tests/unit/lib/middlewares/FileCacheMiddleware/FileCacheMiddlewareProcessResponseStorageTest.php` — new file containing `testProcessResponseStoresCache`, `testProcessResponseWrongCode`, `testProcessResponseWithConfiguredHttpCode`, `testProcessResponseWithWildCardCodes`, `testProcessResponseDoesNotOverwriteExistingCache`, plus `buildResponse`/`buildRequest`/`buildMiddleware` and shared setup.
