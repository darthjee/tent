# Add CacheStalenessMiddlewareBuildDeprecatedAttributesTest

Create `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareBuildDeprecatedAttributesTest.php`, namespace `Tent\Tests\Middlewares\CacheStalenessMiddleware` unchanged, covering deprecated-attribute handling and its warnings. Move these methods verbatim out of `CacheStalenessMiddlewareBuildTest.php`, including the `deprecatedAttributes` data provider used by one of them:

- `testBuildAcceptsDeprecatedAttributeAndLogsWarning` (+ `deprecatedAttributes` data provider)
- `testBuildLogsASingleWarningNamingEveryDeprecatedAttributePresent`
- `testBuildWarnsWhenADeprecatedAttributeIsPresentWithNullValue`
- `testBuildLogsNothingWithoutDeprecatedAttributes`
- `testBuildDoesNotValidateDeprecatedMode`
- `testBuildDoesNotRequireAllowedHeadersInDeprecatedAllowMode`

Duplicate `setUp()`/`tearDown()` as in the original. Duplicate only the private helpers these methods use: `captureLogs()`, `deprecationMessage(string $names)`, `attributes(array $extra = [])`. Keep the `use Tent\Tests\Support\Log\CapturingLoggerInstance;` import, needed by `captureLogs()`.

## Files to Change

- `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareBuildDeprecatedAttributesTest.php` — new file, 6 test methods + 1 data provider moved from the original, with their own `setUp()`/`tearDown()`/helpers.
