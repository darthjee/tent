# Issue: Split source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareSentinelTest.php into smaller files

## Description

Part of Epic #377. Unlike `OutputGuardTest.php` (split in a sibling sub-issue of this same Epic), this file already lives inside its class's per-scenario folder, `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/`, alongside `CacheStalenessMiddlewareBuildTest.php`, `CacheStalenessMiddlewareProcessResponseTest.php` and `CacheStalenessMiddlewareOverlongPathTest.php`. This issue only needs to add further sibling files in that same folder — no new subfolder.

## Problem

`CacheStalenessMiddlewareSentinelTest.php` is 775 lines long, the second largest file in #377's report.

## Solution

Split the file's ~28 test methods into further sibling files in the same `CacheStalenessMiddleware/` folder, namespace unchanged (`Tent\Tests\Middlewares\CacheStalenessMiddleware`):

| Section file | Scenario covered |
| --- | --- |
| `CacheStalenessMiddlewareSentinelLifecycleTest.php` | Writing, taking over, and releasing a sentinel file (`testWritingTheSentinel*`, `testAbandonedSentinel*`, `testFreshSentinelDebounces...`, `testAbandonedLinkIsReplaced...`, `testAbandonedDirectorySentinel...`, `testRefreshWhoseSentinelCouldNotBeWritten...`, `testSlowRefreshKeeps...`, `testRefreshRemovesItsOwnSentinel*`, `testRelease*`, `testFailedUpstreamRequest*`, `testSentinelIsReleasedWhenTheRefresherThrows`) |
| `CacheStalenessMiddlewareSentinelSafetyTest.php` | Filesystem-safety edge cases (`testSentinelIsARegularFileNotWritableByOthers`, `testSentinelReplacesADanglingLink...`, `testLinkToAnExistingOutsideFile...`, `testOnlyTheStartOfAnOversizedSentinelIsRead`, `testDisabledTtlNeverTakesASentinelOver`, `testFifoSentinelIsNeverRead`) |
| `CacheStalenessMiddlewareSentinelAgeTest.php` | Age/freshness computation and the injected clock (`testIsFresh`, `testSentinelWhichCannotBeDatedHasNoAge`, `testEntryAgeIsComputedAgainstTheClock`, `testSentinelHoldsTheTimeOfTheClock`, `testSentinelAge*ByTheClock*`) |
| `CacheStalenessMiddlewareSentinelLoggingTest.php` | Logging of takeover/debounce (`testTakeoverIsLoggedOnceAsAWarning`, `testDebounceIsLoggedAsDebugWithoutAWarning`) |

Refine the exact grouping during `discuss-issue`/`plan-issue` if a better split emerges.

## Testing strategy

Run `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/middlewares/CacheStalenessMiddleware`) before and after and confirm the same number of tests and assertions pass.

## Scope

In scope: moving test methods into new sibling files in the existing folder.

Out of scope: changing any test logic, assertions, or data providers.

Owning agent: `tent`.
