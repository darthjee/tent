# Issue: Split source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareBuildTest.php into smaller files

## Description

Part of Epic #377. Like the other `CacheStalenessMiddleware` splits (sibling sub-issues of this same Epic), this file already lives inside `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/`; only further sibling files are needed, no new subfolder.

## Problem

`CacheStalenessMiddlewareBuildTest.php` is 369 lines long, over the 300-line threshold set in #377.

## Solution

Split the file's 19 test methods into sibling files in the same `CacheStalenessMiddleware/` folder, namespace unchanged:

| Section file | Scenario covered |
| --- | --- |
| `CacheStalenessMiddlewareBuildBasicsTest.php` | Basic option parsing (`testBuildReturnsInstance`, `testBuildParsesMaxAgeSeconds`, `testBuildParsesSnakeCaseMaxAgeSeconds`, `testBuildParsesHost`, `testBuildDefaultsMaxAgeSecondsToZero`) |
| `CacheStalenessMiddlewareBuildDeprecatedAttributesTest.php` | Deprecated-attribute handling and its warnings (`testBuildAcceptsDeprecatedAttributeAndLogsWarning`, `testBuildLogsASingleWarningNamingEveryDeprecatedAttributePresent`, `testBuildWarnsWhenADeprecatedAttributeIsPresentWithNullValue`, `testBuildLogsNothingWithoutDeprecatedAttributes`, `testBuildDoesNotValidateDeprecatedMode`, `testBuildDoesNotRequireAllowedHeadersInDeprecatedAllowMode`) |
| `CacheStalenessMiddlewareBuildEvictOnTest.php` | `evictOn` option parsing and validation (`testBuildDefaultsToEmptyEvictionPolicy`, `testBuildParsesEvictOn`, `testBuildParsesSnakeCaseEvictOn`, `testBuildCamelCaseEvictOnWins`, `testBuildExplicitEmptyEvictOnNeverEvicts`, `testBuildThrowsWhenEvictOnIsNotAnArray`, `testBuildThrowsWhenEvictOnHasInvalidEntry`) |
| `CacheStalenessMiddlewareBuildSentinelTest.php` | Sentinel TTL configuration (`testBuildConfiguresTheSentinelTtl`, `testBuildDatesTheSentinelWithTheRealTime`) |

Refine the exact grouping during `discuss-issue`/`plan-issue` if a better split emerges.

## Testing strategy

Run `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/middlewares/CacheStalenessMiddleware`) before and after and confirm the same number of tests and assertions pass.

## Scope

In scope: moving test methods into new sibling files in the existing folder.

Out of scope: changing any test logic, assertions, or data providers.

Owning agent: `tent`.
