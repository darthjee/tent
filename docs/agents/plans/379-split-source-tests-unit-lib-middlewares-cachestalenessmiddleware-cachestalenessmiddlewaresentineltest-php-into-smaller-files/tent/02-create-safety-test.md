# Create CacheStalenessMiddlewareSentinelSafetyTest.php

Create `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareSentinelSafetyTest.php`, covering filesystem-safety edge cases. Move these 6 methods out of `CacheStalenessMiddlewareSentinelTest.php` verbatim:

- `testSentinelIsARegularFileNotWritableByOthers`
- `testSentinelReplacesADanglingLinkWithoutCreatingItsTarget`
- `testLinkToAnExistingOutsideFileDebouncesWithoutTouchingIt`
- `testOnlyTheStartOfAnOversizedSentinelIsRead`
- `testDisabledTtlNeverTakesASentinelOver` (+ `disabledTtlProvider`)
- `testFifoSentinelIsNeverRead`

Give the class its own `setUp()`/`tearDown()` (same bodies as the original). `tearDown()`'s `$fifoHandle` close and `$fifo` unlink matter here specifically, since `testFifoSentinelIsNeverRead` is the one test that sets `$fifoHandle` and creates the FIFO via `posix_mkfifo()`.

Duplicate these private helpers and constants:

- `buildMiddleware()`, `sentinelState()`, plus the `$scheduled`, `$scheduledContents`, `$refreshes` properties
- `buildStaleRequest()` (used by `setUp()`)
- `assertTakenOverSince()`, `leaveSentinel()`, `invokePrivate()`
- Constants: `TTL`, `UNREADABLE_MESSAGE`

## Files to Change

- `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareSentinelSafetyTest.php` — new file, namespace `Tent\Tests\Middlewares\CacheStalenessMiddleware`, `require_once __DIR__ . '/../../../../support/loader.php';`, same `use` imports as the original file (trim any that end up unused; this file needs `CapturingLoggerInstance` for `testFifoSentinelIsNeverRead`)
