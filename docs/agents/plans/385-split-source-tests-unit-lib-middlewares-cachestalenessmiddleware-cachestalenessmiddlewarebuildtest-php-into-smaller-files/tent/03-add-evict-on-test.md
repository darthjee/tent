# Add CacheStalenessMiddlewareBuildEvictOnTest

Create `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareBuildEvictOnTest.php`, namespace `Tent\Tests\Middlewares\CacheStalenessMiddleware` unchanged, covering `evictOn` option parsing and validation. Move these methods verbatim out of `CacheStalenessMiddlewareBuildTest.php`:

- `testBuildDefaultsToEmptyEvictionPolicy`
- `testBuildParsesEvictOn`
- `testBuildParsesSnakeCaseEvictOn`
- `testBuildCamelCaseEvictOnWins`
- `testBuildExplicitEmptyEvictOnNeverEvicts`
- `testBuildThrowsWhenEvictOnIsNotAnArray`
- `testBuildThrowsWhenEvictOnHasInvalidEntry`

Duplicate `setUp()`/`tearDown()` as in the original. Duplicate only the private helpers these methods use: `attributes(array $extra = [])`, `evictionPolicy(CacheStalenessMiddleware $middleware)`.

## Files to Change

- `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareBuildEvictOnTest.php` — new file, 7 test methods moved from the original, with their own `setUp()`/`tearDown()`/helpers.
