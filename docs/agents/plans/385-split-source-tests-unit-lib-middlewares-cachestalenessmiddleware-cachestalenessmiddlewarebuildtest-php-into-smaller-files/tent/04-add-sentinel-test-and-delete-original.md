# Add CacheStalenessMiddlewareBuildSentinelTest and delete the original

Create `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareBuildSentinelTest.php`, namespace `Tent\Tests\Middlewares\CacheStalenessMiddleware` unchanged, covering sentinel TTL configuration. Move these methods verbatim out of `CacheStalenessMiddlewareBuildTest.php`, including the `sentinelTtlCases` data provider used by one of them:

- `testBuildConfiguresTheSentinelTtl` (+ `sentinelTtlCases` data provider)
- `testBuildDatesTheSentinelWithTheRealTime`

Duplicate `setUp()`/`tearDown()` as in the original. Duplicate only the private helpers these methods use: `attributes(array $extra = [])`, `refreshesScheduledWithSentinel(CacheStalenessMiddleware $middleware, int $sentinelAge)`, `replaceScheduler(CacheStalenessMiddleware $middleware, callable $scheduler)`, `serveStaleHit()`. Keep the imports `serveStaleHit()` and the data provider need: `Tent\Content\CacheHit`, `Tent\Content\ExcludedHeaderFilter`, `Tent\Content\FileCache`, `Tent\Models\FolderLocation`, `Tent\Models\ProcessingRequest`, `Tent\Models\Response`.

Once this file is in place, all 19 original test methods now live in one of the four new sibling files — delete `CacheStalenessMiddlewareBuildTest.php`, since it is now fully superseded, completing the split.

## Files to Change

- `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareBuildSentinelTest.php` — new file, 2 test methods + 1 data provider moved from the original, with their own `setUp()`/`tearDown()`/helpers.
- `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareBuildTest.php` — deleted, now fully superseded by the four new sibling files.
