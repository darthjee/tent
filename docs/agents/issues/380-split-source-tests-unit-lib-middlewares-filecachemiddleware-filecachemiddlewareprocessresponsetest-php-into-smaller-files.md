# Issue: Split source/tests/unit/lib/middlewares/FileCacheMiddleware/FileCacheMiddlewareProcessResponseTest.php into smaller files

## Description

Part of Epic #377. This file already lives inside `source/tests/unit/lib/middlewares/FileCacheMiddleware/`, alongside `FileCacheMiddlewareProcessRequestTest.php` (split in a sibling sub-issue of this same Epic). No new subfolder is needed, only further sibling files in the same folder.

## Problem

`FileCacheMiddlewareProcessResponseTest.php` is 562 lines long, over the 300-line threshold set in #377.

## Solution

Split the file's 30 test methods into sibling files in the same `FileCacheMiddleware/` folder, namespace unchanged:

| Section file | Scenario covered |
| --- | --- |
| `FileCacheMiddlewareProcessResponseStorageTest.php` | Basic store/overwrite/wildcard-code behavior (`testProcessResponseStoresCache`, `testProcessResponseWrongCode`, `testProcessResponseWithConfiguredHttpCode`, `testProcessResponseWithWildCardCodes`, `testProcessResponseDoesNotOverwriteExistingCache`) |
| `FileCacheMiddlewareProcessResponseHeaderGatingTest.php` | `skip_cache_header` / `require_cache_header` gating (`testProcessResponse*SkipCacheHeader*`, `testProcessResponse*RequireCacheHeader*`, plus `testProcessResponseSkipsCacheWriteCaseInsensitively` and `testProcessResponseSkipsCacheWriteWhenBothHeadersConfiguredAndBothPresentInResponse`, whose names don't literally match either wildcard but belong to this same block) |
| `FileCacheMiddlewareProcessResponseHeaderFilteringTest.php` | Stripped/allowed response headers (`testProcessResponseStripsDefaultDangerousHeadersWithZeroConfig`, `testProcessResponseStripsHeadersConfiguredVia*`, `testProcessResponseKeepsOnlyAllowedHeadersWhenModeIsAllow`, `testProcessResponseReturnsUnfilteredResponseToTheCaller`) |
| `FileCacheMiddlewareProcessResponseEvictionTest.php` | Eviction-policy behavior (`testProcessResponseDoesNotStoreEvictedCode`, `testProcessResponseRemovesExistingEntryWhenCodeEvicted`, `testProcessResponseStoresNonEvictedCode`, `testProcessResponseStoresErrorWhenPolicyDisabled`) |
| `FileCacheMiddlewareProcessResponseSkipFlagTest.php` | The `ProcessingRequest` cache-skip flag (`testProcessResponse*CacheSkippedFlag*`, `testProcessResponseStoresNothingWithRequireCacheHeaderWhenFlagIsSet`, `testProcessResponseWithBareRequestFallbackBehavesAsBefore`) |

This accounts for all 30 test methods in the file; none are left uncovered by the grouping above.

`FileCacheMiddlewareProcessResponseHeaderGatingTest.php` ends up the largest of the five (~11 methods, ~280 lines including duplicated setup/helpers) — still under the 300-line threshold, but the one to watch if it grows further.

Each sibling file duplicates the private helper methods it needs (`buildResponse`, `buildRequest`, `buildMiddleware`, `buildEvictingMiddleware`) rather than sharing them via a trait or base class, matching the established pattern in this repo's other split test files (e.g. the `OutputGuard*Test.php` siblings).

Refine the exact grouping during `discuss-issue`/`plan-issue` if a better split emerges.

## Testing strategy

Run `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/middlewares/FileCacheMiddleware`) before and after and confirm the same number of tests and assertions pass.

## Scope

In scope: moving test methods into new sibling files in the existing folder.

Out of scope: changing any test logic, assertions, or data providers.

Owning agent: `tent`.
