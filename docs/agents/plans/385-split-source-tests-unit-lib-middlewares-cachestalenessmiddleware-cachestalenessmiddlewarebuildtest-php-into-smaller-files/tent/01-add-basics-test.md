# Add CacheStalenessMiddlewareBuildBasicsTest

Create `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareBuildBasicsTest.php`, namespace `Tent\Tests\Middlewares\CacheStalenessMiddleware` unchanged, covering basic option parsing. Move these methods verbatim out of `CacheStalenessMiddlewareBuildTest.php`:

- `testBuildReturnsInstance`
- `testBuildParsesMaxAgeSeconds`
- `testBuildParsesSnakeCaseMaxAgeSeconds`
- `testBuildParsesHost`
- `testBuildDefaultsMaxAgeSecondsToZero`

Duplicate `setUp()`/`tearDown()` (the `$cacheDir` property and the `Logger::setInstance()` swap) as in the original. None of these methods call a shared private helper, so none need duplicating here.

## Files to Change

- `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareBuildBasicsTest.php` — new file, 5 test methods moved from the original, with their own `setUp()`/`tearDown()`.
