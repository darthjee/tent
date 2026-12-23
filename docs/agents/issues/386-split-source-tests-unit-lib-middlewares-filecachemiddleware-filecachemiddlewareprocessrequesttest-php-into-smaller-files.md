# Issue: Split source/tests/unit/lib/middlewares/FileCacheMiddleware/FileCacheMiddlewareProcessRequestTest.php into smaller files

## Description

Part of Epic #377. Like `FileCacheMiddlewareProcessResponseTest.php` (split in a sibling sub-issue of this same Epic), this file already lives inside `source/tests/unit/lib/middlewares/FileCacheMiddleware/`; only further sibling files are needed, no new subfolder.

## Problem

`FileCacheMiddlewareProcessRequestTest.php` is 342 lines long, over the 300-line threshold set in #377.

## Solution

Split the file's 17 test methods into sibling files in the same `FileCacheMiddleware/` folder, namespace unchanged:

| Section file | Scenario covered |
| --- | --- |
| `FileCacheMiddlewareProcessRequestBasicsTest.php` | Basic cache-hit/cache-miss behavior and logging (`testProcessRequestReturnsCachedResponseWhenExists`, `testProcessRequestReturnsRequestWhenCacheDoesNotExist`, `testProcessRequestReturnsRequestWhenMethodDoesNotMatch`, `testProcessRequestReturnsRequestWithCustomRequestMethod`, `testLogsDebugWhenServingCached404`, `testLogsDebugForAllCachedStatuses`) |
| `FileCacheMiddlewareProcessRequestHeaderGatingTest.php` | `skip_cache_header` / `require_cache_header` gating on read (`testProcessRequest*SkipCacheHeader*`, `testProcessRequestWithRequireCacheHeaderConfiguredHasNoEffectOnCacheRead`) |
| `FileCacheMiddlewareProcessRequestEvictionTest.php` | Eviction-policy behavior on read (`testProcessRequestTreatsEvictedStoredCodeAsMiss`, `testProcessRequestRemovesEvictedEntryFiles`, `testProcessRequestServesNonMatchingCodeWithEvictOn`, `testProcessRequestServesStoredErrorByDefault`) |
| `FileCacheMiddlewareProcessRequestSkipFlagTest.php` | The cache-skip flag (`testProcessRequestSkipsReadWhenCacheSkippedFlagIsSet`, `testProcessRequestSkipsReadWhenFlagSetAndMatchersWouldPass`, `testProcessRequestDoesNotEvictWhenCacheSkippedFlagIsSet`) |

Refine the exact grouping during `discuss-issue`/`plan-issue` if a better split emerges.

## Testing strategy

Run `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/middlewares/FileCacheMiddleware`) before and after and confirm the same number of tests and assertions pass.

## Scope

In scope: moving test methods into new sibling files in the existing folder.

Out of scope: changing any test logic, assertions, or data providers.

Owning agent: `tent`.
