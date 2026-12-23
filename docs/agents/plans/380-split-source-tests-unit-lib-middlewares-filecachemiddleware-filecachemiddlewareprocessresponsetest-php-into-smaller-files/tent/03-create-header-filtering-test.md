# Create FileCacheMiddlewareProcessResponseHeaderFilteringTest.php

Create `FileCacheMiddlewareProcessResponseHeaderFilteringTest.php` in the same folder, same namespace. Move the 5 stripped/allowed response-header test methods into it verbatim, plus the private helpers they call (`buildResponse`, `buildRequest`, `buildMiddleware`) and shared setup. Do not change any test logic, assertion, or data provider.

## Files to Change

- `source/tests/unit/lib/middlewares/FileCacheMiddleware/FileCacheMiddlewareProcessResponseHeaderFilteringTest.php` — new file containing `testProcessResponseStripsDefaultDangerousHeadersWithZeroConfig`, `testProcessResponseStripsHeadersConfiguredViaExcludedHeaders`, `testProcessResponseStripsHeadersConfiguredViaAdditionalExcludedHeaders`, `testProcessResponseKeepsOnlyAllowedHeadersWhenModeIsAllow`, `testProcessResponseReturnsUnfilteredResponseToTheCaller`, plus `buildResponse`/`buildRequest`/`buildMiddleware` and shared setup.
