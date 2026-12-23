# Extract MiddlewareOrder test group

Create `DefaultProxyRequestHandlerBuildMiddlewareOrderTest.php`, same namespace, with the 3 methods covering `filterQueryParams` and prepend-middleware ordering: `testBuildWithoutFilterQueryParamsDoesNotAddMiddleware`, `testBuildWithFilterQueryParamsAddsMiddleware`, `testBuildWithPrependMiddlewaresRunsBeforeHandlerDefaults`.

Copy verbatim. Bring along `setUp`/`tearDown` (the `$cacheDir` it creates is unused by this group's bodies, which all pass `'cache' => false`, but keep the same `setUp`/`tearDown` shape as the other split files for consistency and because `tearDown` resets the shared `Logger` instance) and the private helpers these methods call: `getMiddlewares()`, `buildRequest()`, `injectHttpClient()`.

Imports needed: `PHPUnit\Framework\TestCase`, `Tent\RequestHandlers\DefaultProxyRequestHandler`, `Tent\RequestHandlers\RequestHandler`, `Tent\Middlewares\FilterQueryParamsMiddleware`, `Tent\Middlewares\SetHeadersMiddleware`, `Tent\Models\ProcessingRequest`, `Tent\Tests\Support\Utils\FileSystemUtils`, `Tent\Http\HttpClientInterface`, `Tent\Log\Logger`, `Tent\Log\LoggerInstance`, `Tent\Log\NullLoggerInstance`.

## Files to Change

- `source/tests/unit/lib/request_handlers/DefaultProxyRequestHandler/DefaultProxyRequestHandlerBuildMiddlewareOrderTest.php` — new file, 3 test methods + `setUp`/`tearDown` + `getMiddlewares`/`buildRequest`/`injectHttpClient` helpers
