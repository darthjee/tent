# Extract Timeout test group

Create `DefaultProxyRequestHandlerBuildTimeoutTest.php`, same namespace, with the 2 methods (one data-provider-driven) covering timeout option validation: `testBuildAcceptsValidTimeouts`, `testBuildRejectsInvalidTimeouts`, plus the static `invalidTimeoutProvider()` data provider it relies on.

Copy verbatim, including the `@dataProvider invalidTimeoutProvider` annotation. Neither method uses `$this->cacheDir` or any of the other private helpers, so this file only needs a minimal `setUp`/`tearDown` pair that swaps `Logger` to/from `NullLoggerInstance` (same as the original, but the `$cacheDir` directory creation/removal can be dropped since nothing in this group reads `$this->cacheDir`).

Imports needed: `PHPUnit\Framework\TestCase`, `Tent\RequestHandlers\DefaultProxyRequestHandler`, `Tent\Log\Logger`, `Tent\Log\LoggerInstance`, `Tent\Log\NullLoggerInstance`.

## Files to Change

- `source/tests/unit/lib/request_handlers/DefaultProxyRequestHandler/DefaultProxyRequestHandlerBuildTimeoutTest.php` — new file, 2 test methods + `invalidTimeoutProvider` + minimal `setUp`/`tearDown`
