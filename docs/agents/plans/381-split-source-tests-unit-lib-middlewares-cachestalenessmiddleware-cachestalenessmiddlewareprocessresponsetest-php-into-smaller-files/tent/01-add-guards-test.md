# Add CacheStalenessMiddlewareProcessResponseGuardsTest

Create `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareProcessResponseGuardsTest.php`, moving the "no refresh is triggered at all" guard-clause methods out of `CacheStalenessMiddlewareProcessResponseTest.php` verbatim, with no change to their logic, assertions or data providers:

- `testNoRefreshWithoutCacheHitMarker`
- `testNoRefreshWhenRequestIsNotAProcessingRequest`
- `testNoRefreshWhenResponseHasNoRequest`
- `testProcessRequestIsAPassThrough`
- `testFreshCacheDoesNotTriggerRefresh`
- `testNoRefreshTriggeredWhenCacheHasNoTimestamp`

Same namespace (`Tent\Tests\Middlewares\CacheStalenessMiddleware`) and `require_once` loader line as the original. Carry over `setUp()`/`tearDown()` plus only the private helpers these six methods actually call (e.g. `buildRequest`, `buildResponse`, `storeCache`, `storeCacheWithoutTimestamp`, `buildMiddleware`, `buildNeverRefreshingMiddleware` — verify against each method's body rather than assuming this exact list), and trim `use` statements to what the file now needs.

## Files to Change

- `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareProcessResponseGuardsTest.php` — new file with the 6 guard-clause test methods plus their required setup/helpers.
