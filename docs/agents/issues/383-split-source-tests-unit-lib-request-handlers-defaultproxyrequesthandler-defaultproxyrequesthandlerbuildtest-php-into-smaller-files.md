# Issue: Split source/tests/unit/lib/request_handlers/DefaultProxyRequestHandler/DefaultProxyRequestHandlerBuildTest.php into smaller files

## Description

Part of Epic #377. This file already lives inside `source/tests/unit/lib/request_handlers/DefaultProxyRequestHandler/`, alongside `DefaultProxyRequestHandlerCachedTest.php` (split in a sibling sub-issue of this same Epic). Only further sibling files are needed, no new subfolder.

## Problem

`DefaultProxyRequestHandlerBuildTest.php` is 432 lines long, over the 300-line threshold set in #377.

## Solution

Split the file's 17 test methods into sibling files in the same `DefaultProxyRequestHandler/` folder, namespace unchanged:

| Section file | Scenario covered |
| --- | --- |
| `DefaultProxyRequestHandlerBuildCacheMiddlewareTest.php` | Whether/how the `FileCacheMiddleware` gets wired in (`testBuildWithCacheFalseDoesNotAddCacheMiddleware`, `testBuildWithCacheFalseCallsHttpClient`, `testBuildWithCustomCachePathAddsCacheMiddleware`, `testBuildWithCustomCachePathServesFromCache`, `testBuildWithoutCacheKeyAddsCacheMiddleware`, `testBuildWith*RequestHasher*`, `testBuildWithRequireCacheHeaderPassesThroughToFileCacheMiddleware`) |
| `DefaultProxyRequestHandlerBuildHeaderFilterTest.php` | Excluded/allowed response headers passed through to `FileCacheMiddleware` (`testBuildDefaultsToDenyModeWithDefaultExcludedHeadersOnFileCacheMiddleware`, `testBuildWith*ExcludedHeaders*`, `testBuildWithAllowModeAnd*`) |
| `DefaultProxyRequestHandlerBuildMiddlewareOrderTest.php` | `filterQueryParams` and prepend-middleware ordering (`testBuildWithoutFilterQueryParamsDoesNotAddMiddleware`, `testBuildWithFilterQueryParamsAddsMiddleware`, `testBuildWithPrependMiddlewaresRunsBeforeHandlerDefaults`) |
| `DefaultProxyRequestHandlerBuildTimeoutTest.php` | Timeout option validation (`testBuildAcceptsValidTimeouts`, `testBuildRejectsInvalidTimeouts`) |

Refine the exact grouping during `discuss-issue`/`plan-issue` if a better split emerges.

## Testing strategy

Run `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/request_handlers/DefaultProxyRequestHandler`) before and after and confirm the same number of tests and assertions pass.

## Scope

In scope: moving test methods into new sibling files in the existing folder.

Out of scope: changing any test logic, assertions, or data providers.

Owning agent: `tent`.
