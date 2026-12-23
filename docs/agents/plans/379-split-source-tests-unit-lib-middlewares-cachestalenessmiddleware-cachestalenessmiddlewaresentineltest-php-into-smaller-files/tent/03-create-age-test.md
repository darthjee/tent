# Create CacheStalenessMiddlewareSentinelAgeTest.php

Create `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareSentinelAgeTest.php`, covering age/freshness computation and the injected clock. Move these 6 methods out of `CacheStalenessMiddlewareSentinelTest.php` verbatim:

- `testIsFresh` (+ `freshnessProvider`)
- `testSentinelWhichCannotBeDatedHasNoAge`
- `testEntryAgeIsComputedAgainstTheClock` (+ `entryAgeProvider`)
- `testSentinelHoldsTheTimeOfTheClock`
- `testSentinelAgeEqualToTheTtlByTheClockDebounces`
- `testSentinelAgeOverTheTtlByTheClockIsTakenOver`

Give the class its own `setUp()`/`tearDown()` (same bodies as the original).

Duplicate these private helpers and constants:

- `buildMiddleware()`, `sentinelState()`, plus the `$scheduled`, `$scheduledContents`, `$refreshes` properties
- `buildStaleRequest()` (used by `setUp()`)
- `invokePrivate()`, `fixedClock()`, `setEntryTimestamp()`
- Constant: `TTL` (used by `freshnessProvider`)

## Files to Change

- `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareSentinelAgeTest.php` — new file, namespace `Tent\Tests\Middlewares\CacheStalenessMiddleware`, `require_once __DIR__ . '/../../../../support/loader.php';`, same `use` imports as the original file (trim any that end up unused)
