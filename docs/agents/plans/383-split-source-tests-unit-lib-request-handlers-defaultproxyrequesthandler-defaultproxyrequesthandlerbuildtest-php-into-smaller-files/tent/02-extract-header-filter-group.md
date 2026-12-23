# Extract HeaderFilter test group

Create `DefaultProxyRequestHandlerBuildHeaderFilterTest.php`, same namespace, with the 5 methods covering excluded/allowed response headers passed through to `FileCacheMiddleware`: `testBuildDefaultsToDenyModeWithDefaultExcludedHeadersOnFileCacheMiddleware`, `testBuildWithExcludedHeadersPassesThroughToFileCacheMiddleware`, `testBuildWithAdditionalExcludedHeadersPassesThroughToFileCacheMiddleware`, `testBuildWithAllowModeAndAllowedHeadersPassesThroughToFileCacheMiddleware`, `testBuildWithAllowModeAndMissingAllowedHeadersThrows`.

Copy verbatim. Bring along `setUp`/`tearDown` (creates/removes `$cacheDir`, swaps `Logger`) and the private helpers these methods call: `getMiddlewares()` and `getHeaderFilter()` (which itself calls `getMiddlewares()`).

Imports needed: `PHPUnit\Framework\TestCase`, `Tent\Content\AllowedHeaderFilter`, `Tent\Content\ExcludedHeaderFilter`, `Tent\RequestHandlers\DefaultProxyRequestHandler`, `Tent\Middlewares\FileCacheMiddleware`, `Tent\Tests\Support\Utils\FileSystemUtils`, `Tent\Models\Response`, `Tent\Log\Logger`, `Tent\Log\LoggerInstance`, `Tent\Log\NullLoggerInstance`.

## Files to Change

- `source/tests/unit/lib/request_handlers/DefaultProxyRequestHandler/DefaultProxyRequestHandlerBuildHeaderFilterTest.php` — new file, 5 test methods + `setUp`/`tearDown` + `getMiddlewares`/`getHeaderFilter` helpers
