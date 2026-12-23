# Add CacheStalenessMiddlewareProcessResponseRefreshTest

Create `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareProcessResponseRefreshTest.php`, moving the stale-refresh flow methods out of `CacheStalenessMiddlewareProcessResponseTest.php` verbatim, with no change to their logic, assertions or data providers:

- `testStaleCacheServesUnmodifiedResponse`
- `testStaleCacheTriggersRefreshExactlyOnce`
- `testStaleCacheRefreshRepopulatesCacheEntry`
- `testRefreshUsesTheHeaderFilterOfTheCacheHit`
- `testRefreshIgnoresDeprecatedHeaderFilterOptions`
- `testChecksAndRefreshesTheEntryOfTheCacheHit`
- `testDebounceSkipsSecondRefreshWhileFirstInFlight`
- `testSentinelIsRemovedAfterRefreshCompletes`
- `testLogsStalenessDetection`
- `testReusesMemoizedHashFromFileCacheMiddlewareConfiguredWithCustomHasher`

Same namespace (`Tent\Tests\Middlewares\CacheStalenessMiddleware`) and `require_once` loader line as the original. Carry over `setUp()`/`tearDown()` plus only the private helpers these ten methods actually call (e.g. `buildStaleRequest`, `clientReturning`, `buildMiddleware`, `inject`, `storeCache`, `overrideTimestamp`, `serveFromCache`, `buildResponse` — verify against each method's body rather than assuming this exact list), and trim `use` statements to what the file now needs.

## Files to Change

- `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareProcessResponseRefreshTest.php` — new file with the 10 refresh-flow test methods plus their required setup/helpers.
