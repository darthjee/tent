# Issue: Split source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareProcessResponseTest.php into smaller files

## Description

Part of Epic #377. Like the `CacheStalenessMiddlewareSentinelTest.php` split (sibling sub-issue of this same Epic), this file already lives inside `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/`; only further sibling files are needed, no new subfolder.

## Problem

`CacheStalenessMiddlewareProcessResponseTest.php` is 556 lines long, over the 300-line threshold set in #377.

## Solution

Split the file's ~25 test methods into sibling files in the same `CacheStalenessMiddleware/` folder, namespace unchanged:

| Section file | Scenario covered |
| --- | --- |
| `CacheStalenessMiddlewareProcessResponseGuardsTest.php` | When no refresh is triggered at all (`testNoRefreshWithoutCacheHitMarker`, `testNoRefreshWhenRequestIsNotAProcessingRequest`, `testNoRefreshWhenResponseHasNoRequest`, `testProcessRequestIsAPassThrough`, `testFreshCacheDoesNotTriggerRefresh`, `testNoRefreshTriggeredWhenCacheHasNoTimestamp`) |
| `CacheStalenessMiddlewareProcessResponseRefreshTest.php` | The stale-refresh flow itself (`testStaleCache*`, `testRefreshUsesTheHeaderFilterOfTheCacheHit`, `testRefreshIgnoresDeprecatedHeaderFilterOptions`, `testChecksAndRefreshesTheEntryOfTheCacheHit`, `testDebounceSkipsSecondRefreshWhileFirstInFlight`, `testSentinelIsRemovedAfterRefreshCompletes`, `testLogsStalenessDetection`, `testReusesMemoizedHashFromFileCacheMiddlewareConfiguredWithCustomHasher`) |
| `CacheStalenessMiddlewareProcessResponseEvictionTest.php` | `evictOn` eviction behavior on refresh (`test*EvictsEntry*`, `testKeepsEntry*`, `testDoesNotEvictWhenRefreshThrows`, `testTransportFailureKeepsTheEntryAndRemovesTheSentinel`, `testSentinelIsRemovedAfterEviction`, `testEvictionLogsWarningWithCode`) |
| `CacheStalenessMiddlewareProcessResponseSkipFlagTest.php` | The cache-skip flag (`testNoRefreshScheduledWhenCacheSkippedFlagIsSet`, `testNoRefreshNorEvictionWhenCacheSkippedFlagIsSetWithEvictOn`) |

Refine the exact grouping during `discuss-issue`/`plan-issue` if a better split emerges.

## Testing strategy

Run `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/middlewares/CacheStalenessMiddleware`) before and after and confirm the same number of tests and assertions pass.

## Scope

In scope: moving test methods into new sibling files in the existing folder.

Out of scope: changing any test logic, assertions, or data providers.

Owning agent: `tent`.
