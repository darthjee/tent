# Create CacheStalenessMiddlewareSentinelLoggingTest.php

Create `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareSentinelLoggingTest.php`, covering logging of takeover/debounce. Move these 2 methods out of `CacheStalenessMiddlewareSentinelTest.php` verbatim:

- `testTakeoverIsLoggedOnceAsAWarning`
- `testDebounceIsLoggedAsDebugWithoutAWarning`

Give the class its own `setUp()`/`tearDown()` (same bodies as the original).

Duplicate these private helpers and constants:

- `buildMiddleware()`, `sentinelState()`, plus the `$scheduled`, `$scheduledContents`, `$refreshes` properties
- `buildStaleRequest()` (used by `setUp()`)
- `leaveSentinel()`
- Constant: `TTL`

## Files to Change

- `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareSentinelLoggingTest.php` — new file, namespace `Tent\Tests\Middlewares\CacheStalenessMiddleware`, `require_once __DIR__ . '/../../../../support/loader.php';`, same `use` imports as the original file (trim any that end up unused; this file needs `CapturingLoggerInstance`)
