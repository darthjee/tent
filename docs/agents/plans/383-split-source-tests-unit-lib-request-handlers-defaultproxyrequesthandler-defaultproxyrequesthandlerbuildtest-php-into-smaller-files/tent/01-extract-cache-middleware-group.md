# Extract CacheMiddleware test group

Create `DefaultProxyRequestHandlerBuildCacheMiddlewareTest.php`, namespace `Tent\Tests\RequestHandlers\DefaultProxyRequestHandler`, with the 8 methods that cover whether/how `FileCacheMiddleware` gets wired in: `testBuildWithCacheFalseDoesNotAddCacheMiddleware`, `testBuildWithCacheFalseCallsHttpClient`, `testBuildWithCustomCachePathAddsCacheMiddleware`, `testBuildWithCustomCachePathServesFromCache`, `testBuildWithoutCacheKeyAddsCacheMiddleware`, `testBuildWithRequestHasherPassesThroughToFileCacheMiddleware`, `testBuildWithoutRequestHasherDefaultsToQueryRequestHasherOnFileCacheMiddleware`, `testBuildWithRequireCacheHeaderPassesThroughToFileCacheMiddleware`.

Copy verbatim, no logic changes. Bring along the `setUp`/`tearDown` pair (creates/removes `$cacheDir`, swaps `Logger` to/from `NullLoggerInstance`) and the private helpers these methods call: `buildRequest()`, `warmCache()`, `injectHttpClient()`, `getMiddlewares()`. Leave the original file untouched for now (the duplicate exists in both places until step 5).

Imports needed: `PHPUnit\Framework\TestCase`, `Tent\RequestHandlers\DefaultProxyRequestHandler`, `Tent\Middlewares\FileCacheMiddleware`, `Tent\Models\ProcessingRequest`, `Tent\Tests\Support\Utils\FileSystemUtils`, `Tent\Models\FolderLocation`, `Tent\Content\FileCache`, `Tent\Models\Response`, `Tent\Http\HttpClientInterface`, `Tent\Log\Logger`, `Tent\Log\LoggerInstance`, `Tent\Log\NullLoggerInstance`, `Tent\Tests\Support\Cache\DummyRequestHasher`, plus `use Tent\Cache\QueryRequestHasher;`-free fully-qualified reference already present in the original (`\Tent\Cache\QueryRequestHasher::class`) — keep it fully qualified as in the source, no new `use` needed for that one.

## Files to Change

- `source/tests/unit/lib/request_handlers/DefaultProxyRequestHandler/DefaultProxyRequestHandlerBuildCacheMiddlewareTest.php` — new file, 8 test methods + `setUp`/`tearDown` + `buildRequest`/`warmCache`/`injectHttpClient`/`getMiddlewares` helpers
