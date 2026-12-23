# Add CacheStalenessMiddlewareProcessResponseEvictionTest

Create `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareProcessResponseEvictionTest.php`, moving the `evictOn` eviction-behavior-on-refresh methods out of `CacheStalenessMiddlewareProcessResponseTest.php` verbatim, with no change to their logic, assertions or data providers:

- `testEvictsEntryWhenRefreshMatchesEvictOn`
- `testEvictsEntryOnWildcardFamily`
- `testKeepsEntryWhenCodeDoesNotMatchEvictOn`
- `testKeepsEntryByDefaultOn4xx`
- `testDoesNotEvictWhenRefreshThrows`
- `testTransportFailureKeepsTheEntryAndRemovesTheSentinel`
- `testSentinelIsRemovedAfterEviction`
- `testEvictionLogsWarningWithCode`

Same namespace (`Tent\Tests\Middlewares\CacheStalenessMiddleware`) and `require_once` loader line as the original. Carry over `setUp()`/`tearDown()` plus only the private helpers these eight methods actually call (e.g. `buildStaleRequest`, `clientReturning`, `buildEvictingMiddleware`, `storeCache`, `serveFromCache` — verify against each method's body rather than assuming this exact list), and trim `use` statements to what the file now needs.

## Files to Change

- `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareProcessResponseEvictionTest.php` — new file with the 8 eviction-behavior test methods plus their required setup/helpers.
