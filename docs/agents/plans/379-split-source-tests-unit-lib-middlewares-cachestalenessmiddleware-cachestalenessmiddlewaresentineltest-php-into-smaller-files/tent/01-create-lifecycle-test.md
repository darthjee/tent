# Create CacheStalenessMiddlewareSentinelLifecycleTest.php

Create `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareSentinelLifecycleTest.php`, covering writing, taking over, and releasing a sentinel file. Move these 15 methods out of `CacheStalenessMiddlewareSentinelTest.php` verbatim (same bodies, same `@dataProvider` annotations):

- `testWritingTheSentinelReplacesALinkWithoutTouchingItsTarget`
- `testWritingTheSentinelReturnsTheWrittenTimestamp`
- `testAbandonedSentinelIsTakenOver` (+ `abandonedSentinelProvider`)
- `testFreshSentinelDebouncesWithoutBeingTouched` (+ `freshSentinelProvider`)
- `testAbandonedLinkIsReplacedWithoutTouchingItsTarget`
- `testAbandonedDirectorySentinelStillSchedulesTheRefresh`
- `testRefreshWhoseSentinelCouldNotBeWrittenRemovesNothing`
- `testSlowRefreshKeepsTheSentinelOfTheRefreshWhichTookItOver`
- `testRefreshRemovesItsOwnSentinelSilently`
- `testRefreshRemovesItsOwnSentinelWhenItNeverExpires`
- `testReleaseOnlyRemovesAnOwnedSentinel` (+ `releaseProvider`)
- `testReleaseKeepsADirectorySentinel`
- `testFailedUpstreamRequestRemovesItsOwnSentinel`
- `testFailedUpstreamRequestKeepsTheSentinelWhichTookItOver`
- `testSentinelIsReleasedWhenTheRefresherThrows` (+ `thrownRefreshProvider`)

Give the class its own `setUp()`/`tearDown()` (same bodies as the original — `$testDir`, `$outsideFile`, `$fifo`, `$location`, `$request`, `$sentinel`, `$umask` properties, `Logger::setInstance`, `FileSystemUtils::removeDirRecursive`) even though `$fifo`/`$outsideFile` are only exercised indirectly here (the original's `buildStaleRequest()` and shared setup touch them); this mirrors how every `OutputGuard*Test.php` file duplicates the full `setUp`/`tearDown` regardless of which parts each file's own tests exercise.

Duplicate these private helpers and constants (copy as-is, do not alter their logic):

- `buildMiddleware()`, `sentinelState()` (required together — `buildMiddleware()`'s default scheduler calls `sentinelState()`), plus the `$scheduled`, `$scheduledContents`, `$refreshes` properties they populate
- `buildStaleRequest()` (used by `setUp()`)
- `leaveSentinel()`, `assertTakenOverSince()`, `invokePrivate()`, `messagesAt()`, `fixedClock()`, `buildDeferringMiddleware()`, `failingHttpClient()`, `serveStaleHit()`
- Constants: `TTL`, `OVERFLOWING_TIMESTAMP`, `OUTLIVED_MESSAGE`, `NOT_WRITTEN_MESSAGE`, `REMOVED_MESSAGE`, `UNREADABLE_MESSAGE`

## Files to Change

- `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareSentinelLifecycleTest.php` — new file, namespace `Tent\Tests\Middlewares\CacheStalenessMiddleware`, `require_once __DIR__ . '/../../../../support/loader.php';`, same `use` imports as the original file (trim any that end up unused)
